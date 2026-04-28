<?php

use Adianti\Core\AdiantiCoreApplication;
use Adianti\Control\TAction;
use Adianti\Control\TPage;
use Adianti\Database\TTransaction;
use Adianti\Registry\TSession;
use Adianti\Widget\Base\TElement;
use Adianti\Widget\Container\TPanelGroup;
use Adianti\Widget\Container\TVBox;
use Adianti\Widget\Datagrid\TDataGrid;
use Adianti\Widget\Datagrid\TDataGridAction;
use Adianti\Widget\Datagrid\TDataGridColumn;
use Adianti\Widget\Dialog\TMessage;
use Adianti\Widget\Form\TEntry;
use Adianti\Wrapper\BootstrapDatagridWrapper;
use Adianti\Wrapper\BootstrapFormBuilder;

require_once __DIR__ . '/InternetPointsConsult.php';

class ConsultaPontosInternet extends InternetPointsConsult
{
    private const SESSAO_FILTRO = 'ConsultaPontosInternet_dados_filtro';

    private $form;
    private $datagrid;
    private $resultContent;

    public function __construct()
    {
        parent::__construct();

        $style = new TElement('style');
        $style->add('
            .internet-lookup-panel { margin-bottom: 18px; }
            .internet-lookup-empty {
                padding: 20px;
                border: 1px dashed #c7d5e6;
                border-radius: 12px;
                background: #f8fbff;
                color: #5b6b7c;
            }
            .internet-lookup-card {
                display: grid;
                grid-template-columns: minmax(280px, 1fr) minmax(320px, 1.2fr);
                gap: 18px;
                align-items: stretch;
            }
            .internet-lookup-summary {
                border: 1px solid #d8e5f2;
                border-radius: 14px;
                padding: 18px;
                background: linear-gradient(180deg, #ffffff 0%, #f6fbff 100%);
            }
            .internet-lookup-title {
                margin: 0 0 6px 0;
                font-size: 20px;
                font-weight: 700;
                color: #17324d;
            }
            .internet-lookup-subtitle {
                margin: 0 0 18px 0;
                color: #5a6d80;
                font-size: 13px;
            }
            .internet-lookup-grid {
                display: grid;
                grid-template-columns: 1fr 1fr;
                gap: 12px;
            }
            .internet-lookup-item {
                padding: 12px;
                border-radius: 12px;
                background: #eef6ff;
                border: 1px solid #d6e7fb;
            }
            .internet-lookup-item.full { grid-column: 1 / -1; }
            .internet-lookup-label {
                display: block;
                margin-bottom: 4px;
                font-size: 11px;
                text-transform: uppercase;
                letter-spacing: 0.08em;
                color: #4f7ca7;
                font-weight: 700;
            }
            .internet-lookup-value {
                color: #17324d;
                font-size: 14px;
                font-weight: 600;
                word-break: break-word;
            }
            .internet-lookup-note {
                margin-top: 16px;
                font-size: 12px;
                color: #6d7d8d;
            }
            .internet-lookup-map {
                min-height: 420px;
                border-radius: 14px;
                overflow: hidden;
                border: 1px solid #d8e5f2;
                background: #e9f2fb;
            }
            .internet-lookup-map iframe {
                width: 100%;
                height: 100%;
                min-height: 420px;
                border: 0;
            }
            @media (max-width: 992px) {
                .internet-lookup-card,
                .internet-lookup-grid {
                    grid-template-columns: 1fr;
                }
            }
        ');

        $this->form = new BootstrapFormBuilder('form_consulta_pontos_internet');
        $this->form->setFormTitle('Consultar Pontos de Internet');

        $busca = new TEntry('busca');
        $busca->setSize('100%');
        $busca->placeholder = 'Busque por local, IP, porta, usuario ou observacoes';
        $busca->disableAutoComplete();

        $linhaBusca = $this->form->addFields([$busca]);
        $linhaBusca->layout = ['col-sm-12'];

        $this->form->setData(TSession::getValue(self::SESSAO_FILTRO));
        $this->form->addAction('Pesquisar', new TAction([$this, 'aoPesquisar']), 'fa:search blue');
        $this->form->addAction('Limpar', new TAction([$this, 'aoLimpar']), 'fa:eraser red');
        $this->form->addAction('Voltar', new TAction(['PontosInternet', 'aoRecarregar']), 'fa:arrow-left');

        $this->resultContent = new TElement('div');
        $this->resultContent->class = 'internet-lookup-empty';
        $this->resultContent->add('Clique em "Localizar" em um ponto para consultar a localizacao aproximada do IP.');

        $resultPanel = new TPanelGroup('Localizacao do Ponto');
        $resultPanel->class = 'internet-lookup-panel';
        $resultPanel->add($this->resultContent);

        $this->datagrid = new BootstrapDatagridWrapper(new TDataGrid);
        $this->datagrid->style = 'width: 100%';
        $this->datagrid->disableDefaultClick();

        $colId = new TDataGridColumn('display_index', 'ID', 'center', '6%');
        $colLocal = new TDataGridColumn('local', 'Local', 'left', '18%');
        $colIp = new TDataGridColumn('IP', 'IP real', 'center', '13%');
        $colPorta = new TDataGridColumn('porta_de_acesso', 'Porta', 'center', '8%');
        $colUsuario = new TDataGridColumn('usuario', 'Usuario', 'left', '18%');
        $colObservacao = new TDataGridColumn('observacao', 'Observacoes', 'left', '24%');

        foreach ([$colId, $colLocal, $colIp, $colPorta, $colUsuario, $colObservacao] as $column)
        {
            $this->datagrid->addColumn($column);
        }

        $actionLocate = new TDataGridAction([$this, 'aoLocalizar']);
        $actionLocate->setButtonClass('btn btn-default');
        $actionLocate->setLabel('Localizar');
        $actionLocate->setImage('fa:map-marker-alt blue');
        $actionLocate->setField('id');
        $this->datagrid->addAction($actionLocate);

        $this->datagrid->createModel();

        $panel = new TPanelGroup('Consulta de Pontos');
        $panel->add($this->form);
        $panel->add($this->datagrid);

        $container = new TVBox;
        $container->style = 'width: 100%';
        $container->add($style);
        $container->add($resultPanel);
        $container->add($panel);

        parent::add($container);

        $this->aoRecarregar();
    }

    public function aoPesquisar($param = null)
    {
        $data = new stdClass;
        $data->busca = trim((string) ($param['busca'] ?? ''));

        TSession::setValue(self::SESSAO_FILTRO, $data);

        $params = ['busca' => $data->busca];
        if (!empty($param['lookup_id']))
        {
            $params['lookup_id'] = (int) $param['lookup_id'];
        }

        AdiantiCoreApplication::loadPage(__CLASS__, 'aoRecarregar', $params);
    }

    public function aoRecarregar($param = null)
    {
        try
        {
            $this->datagrid->clear();

            $busca = $this->resolverBusca($param);

            TTransaction::open('databaserede');
            $conn = TTransaction::get();

            $sql = 'SELECT `id`, `local`, `IP`, `porta_de_acesso`, `usuario`, `observacao`
                    FROM `pontos-de-rede`';

            $params = [];

            if ($busca !== '')
            {
                $sql .= ' WHERE `local` LIKE ?
                            OR `IP` LIKE ?
                            OR `porta_de_acesso` LIKE ?
                            OR `usuario` LIKE ?
                            OR `observacao` LIKE ?';

                $termo = '%' . $busca . '%';
                $params = [$termo, $termo, $termo, $termo, $termo];
            }

            $sql .= ' ORDER BY `id` ASC';

            $stmt = $conn->prepare($sql);
            $stmt->execute($params);
            $registros = $stmt->fetchAll(PDO::FETCH_OBJ);

            $posicao = 1;
            foreach ($registros as $registro)
            {
                $registro->display_index = $posicao;
                $this->datagrid->addItem($registro);
                $posicao++;
            }

            $lookupId = !empty($param['lookup_id']) ? (int) $param['lookup_id'] : 0;
            $this->renderizarResultadoConsulta($conn, $lookupId);

            TTransaction::close();

            $this->form->setData((object) ['busca' => $busca]);
            TSession::setValue(self::SESSAO_FILTRO, (object) ['busca' => $busca]);
        }
        catch (Exception $e)
        {
            if (TTransaction::get())
            {
                TTransaction::rollback();
            }

            new TMessage('error', $e->getMessage());
        }
    }

    public static function aoLocalizar($param = null)
    {
        $filters = TSession::getValue(self::SESSAO_FILTRO);
        $busca = trim((string) ($filters->busca ?? ''));

        AdiantiCoreApplication::loadPage(__CLASS__, 'aoRecarregar', [
            'busca' => $busca,
            'lookup_id' => (int) ($param['id'] ?? 0),
        ]);
    }

    public static function aoLimpar($param = null)
    {
        TSession::setValue(self::SESSAO_FILTRO, null);
        AdiantiCoreApplication::loadPage(__CLASS__, 'aoRecarregar');
    }

    private function resolverBusca($param)
    {
        if (isset($param['busca']))
        {
            return trim((string) $param['busca']);
        }

        $filters = TSession::getValue(self::SESSAO_FILTRO);
        return trim((string) ($filters->busca ?? ''));
    }

    private function renderizarResultadoConsulta(PDO $conn, $lookupId)
    {
        $this->resultContent->clearChildren();

        if ($lookupId <= 0)
        {
            $this->resultContent->class = 'internet-lookup-empty';
            $this->resultContent->add('Clique em "Localizar" em um ponto para consultar a localizacao aproximada do IP.');
            return;
        }

        $point = $this->buscarPontoPorId($conn, $lookupId);

        if (!$point)
        {
            throw new Exception('Ponto de internet nao encontrado para consulta.');
        }

        $geo = $this->consultarGeolocalizacaoPorIp((string) $point['IP']);
        $mapUrl = $this->montarUrlMapa((float) $geo['latitude'], (float) $geo['longitude']);

        $wrapper = new TElement('div');
        $wrapper->class = 'internet-lookup-card';

        $summary = new TElement('div');
        $summary->class = 'internet-lookup-summary';

        $title = new TElement('h3');
        $title->class = 'internet-lookup-title';
        $title->add($this->escapar((string) $point['local']));

        $subtitle = new TElement('p');
        $subtitle->class = 'internet-lookup-subtitle';
        $subtitle->add('Resultado aproximado para o IP ' . $this->escapar((string) $point['IP']) . '.');

        $grid = new TElement('div');
        $grid->class = 'internet-lookup-grid';
        $grid->add($this->montarItemInfo('IP consultado', $point['IP']));
        $grid->add($this->montarItemInfo('Cidade', $geo['city'] ?? '-'));
        $grid->add($this->montarItemInfo('Regiao', $geo['region'] ?? '-'));
        $grid->add($this->montarItemInfo('Pais', $geo['country'] ?? '-'));
        $grid->add($this->montarItemInfo('CEP', $geo['postal'] ?? '-'));
        $grid->add($this->montarItemInfo('Continente', $geo['continent'] ?? '-'));
        $grid->add($this->montarItemInfo('Fuso horario', $geo['timezone']['id'] ?? ($geo['timezone'] ?? '-')));
        $grid->add($this->montarItemInfo('Latitude / Longitude', $geo['latitude'] . ', ' . $geo['longitude'], true));
        $grid->add($this->montarItemInfo('Organizacao / ASN', trim(($geo['connection']['org'] ?? '-') . ' / ' . ($geo['connection']['asn'] ?? '-')), true));

        $note = new TElement('div');
        $note->class = 'internet-lookup-note';
        $note->add('A localizacao por IP e aproximada e normalmente aponta para a cidade, regiao ou provedor, nao para o endereco exato.');

        $summary->add($title);
        $summary->add($subtitle);
        $summary->add($grid);
        $summary->add($note);

        $map = new TElement('div');
        $map->class = 'internet-lookup-map';

        $iframe = new TElement('iframe');
        $iframe->src = $mapUrl;
        $iframe->loading = 'lazy';
        $iframe->referrerpolicy = 'no-referrer-when-downgrade';
        $map->add($iframe);

        $wrapper->add($summary);
        $wrapper->add($map);

        $this->resultContent->class = '';
        $this->resultContent->add($wrapper);
    }

    private function buscarPontoPorId(PDO $conn, $id)
    {
        $stmt = $conn->prepare('SELECT `id`, `local`, `IP`, `porta_de_acesso`, `usuario`, `observacao`
                                FROM `pontos-de-rede`
                                WHERE `id` = ?');
        $stmt->execute([(int) $id]);

        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    private function consultarGeolocalizacaoPorIp($ip)
    {
        $ip = trim((string) $ip);

        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE))
        {
            throw new Exception('O IP informado para este ponto nao e publico ou nao e valido para consulta externa.');
        }

        $url = 'https://ipwho.is/' . rawurlencode($ip);
        $response = $this->requisicaoHttpGet($url);

        if ($response === '')
        {
            throw new Exception('Nao foi possivel consultar a geolocalizacao do IP no momento.');
        }

        $data = json_decode($response, true);

        if (!is_array($data))
        {
            throw new Exception('A resposta da consulta de geolocalizacao veio invalida.');
        }

        if (isset($data['success']) && $data['success'] === false)
        {
            $reason = !empty($data['message']) ? $data['message'] : 'Erro desconhecido';
            throw new Exception('Falha ao consultar o IP: ' . $reason);
        }

        if (!isset($data['latitude'], $data['longitude']))
        {
            throw new Exception('A API nao retornou latitude e longitude para este IP.');
        }

        return $data;
    }

    private function requisicaoHttpGet($url)
    {
        if (function_exists('curl_init'))
        {
            [$response, $httpCode, $error] = $this->executarRequisicaoCurl($url, true);

            if ($response === false && $error)
            {
                [$response, $httpCode, $error] = $this->executarRequisicaoCurl($url, false);
            }

            if ($response !== false && $httpCode >= 200 && $httpCode < 300)
            {
                return (string) $response;
            }

            if ($error !== '')
            {
                throw new Exception('Erro de conexao ao consultar geolocalizacao: ' . $error);
            }
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 12,
                'header' => "User-Agent: Gerenciador-de-chamados/1.0\r\n",
            ],
        ]);

        $response = @file_get_contents($url, false, $context);

        return $response !== false ? (string) $response : '';
    }

    private function executarRequisicaoCurl($url, $verifySsl)
    {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 12);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, $verifySsl);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, $verifySsl ? 2 : 0);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Gerenciador-de-chamados/1.0');

        $response = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        return [$response, $httpCode, $error];
    }

    private function montarUrlMapa($latitude, $longitude)
    {
        $delta = 0.18;
        $left = $longitude - $delta;
        $right = $longitude + $delta;
        $bottom = $latitude - $delta;
        $top = $latitude + $delta;

        return 'https://www.openstreetmap.org/export/embed.html?bbox='
            . rawurlencode($left . ',' . $bottom . ',' . $right . ',' . $top)
            . '&layer=mapnik&marker='
            . rawurlencode($latitude . ',' . $longitude);
    }

    private function montarItemInfo($label, $value, $full = false)
    {
        $item = new TElement('div');
        $item->class = $full ? 'internet-lookup-item full' : 'internet-lookup-item';

        $title = new TElement('span');
        $title->class = 'internet-lookup-label';
        $title->add($this->escapar((string) $label));

        $content = new TElement('div');
        $content->class = 'internet-lookup-value';
        $content->add($this->escapar(trim((string) $value) !== '' ? (string) $value : '-'));

        $item->add($title);
        $item->add($content);

        return $item;
    }

    private function escapar($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}
?>
