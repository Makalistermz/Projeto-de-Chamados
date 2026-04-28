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

class InternetPointsConsult extends TPage
{
    private const SESSAO_FILTRO = 'InternetPointsConsult_dados_filtro';

    private $formulario;
    private $gradeDados;
    private $conteudoResultado;

    public function __construct()
    {
        parent::__construct();

        $estilo = new TElement('style');
        $estilo->add(self::obterCssConsultaPontos());

        $this->formulario = new BootstrapFormBuilder('form_consulta_pontos_internet');
        $this->formulario->setFormTitle('Consultar Pontos de Internet');

        $busca = new TEntry('busca');
        $busca->setSize('100%');
        $busca->placeholder = 'Busque por local, IP, porta, usuario ou observacoes';
        $busca->disableAutoComplete();

        $linhaBusca = $this->formulario->addFields([$busca]);
        $linhaBusca->layout = ['col-sm-12'];

        $this->formulario->setData(TSession::getValue(self::SESSAO_FILTRO));
        $this->formulario->addAction('Pesquisar', new TAction([$this, 'aoPesquisar']), 'fa:search blue');
        $this->formulario->addAction('Limpar', new TAction([$this, 'aoLimpar']), 'fa:eraser red');
        $this->formulario->addAction('Voltar', new TAction(['InternetPoints', 'aoRecarregar']), 'fa:arrow-left');

        $this->conteudoResultado = new TElement('div');
        $this->conteudoResultado->class = 'internet-lookup-empty';
        $this->conteudoResultado->add('Clique em "Localizar" em um ponto para consultar a localização aproximada do IP.');

        $painelResultado = new TPanelGroup('Localização do Ponto');
        $painelResultado->class = 'internet-lookup-panel';
        $painelResultado->add($this->conteudoResultado);

        $this->gradeDados = new BootstrapDatagridWrapper(new TDataGrid);
        $this->gradeDados->style = 'width: 100%';
        $this->gradeDados->disableDefaultClick();

        $colunaId = new TDataGridColumn('display_index', 'ID', 'center', '6%');
        $colunaLocal = new TDataGridColumn('local', 'Local', 'left', '18%');
        $colunaIp = new TDataGridColumn('IP', 'IP real', 'center', '13%');
        $colunaPorta = new TDataGridColumn('porta_de_acesso', 'Porta', 'center', '8%');
        $colunaUsuario = new TDataGridColumn('usuario', 'Usuario', 'left', '18%');
        $colunaObservacao = new TDataGridColumn('observacao', 'Observacoes', 'left', '24%');

        foreach ([$colunaId, $colunaLocal, $colunaIp, $colunaPorta, $colunaUsuario, $colunaObservacao] as $column)
        {
            $this->gradeDados->addColumn($column);
        }

        $acaoLocalizar = new TDataGridAction([$this, 'aoLocalizar']);
        $acaoLocalizar->setButtonClass('btn btn-default');
        $acaoLocalizar->setLabel('Localizar');
        $acaoLocalizar->setImage('fa:map-marker-alt blue');
        $acaoLocalizar->setField('id');
        $this->gradeDados->addAction($acaoLocalizar);

        $this->gradeDados->createModel();

        $painel = new TPanelGroup('Consulta de Pontos');
        $painel->add($this->formulario);
        $painel->add($this->gradeDados);

        $conteiner = new TVBox;
        $conteiner->style = 'width: 100%';
        $conteiner->add($estilo);
        $conteiner->add($painelResultado);
        $conteiner->add($painel);

        parent::add($conteiner);

        $this->aoRecarregar();
    }

    public function aoPesquisar($param = null)
    {
        $dados = new stdClass;
        $dados->busca = trim((string) ($param['busca'] ?? ''));

        TSession::setValue(self::SESSAO_FILTRO, $dados);

        $parametros = ['busca' => $dados->busca];
        if (!empty($param['lookup_id']))
        {
            $parametros['lookup_id'] = (int) $param['lookup_id'];
        }

        AdiantiCoreApplication::loadPage(__CLASS__, 'aoRecarregar', $parametros);
    }

    public function aoRecarregar($param = null)
    {
        try
        {
            $this->gradeDados->clear();

            $busca = $this->resolverBusca($param);

            TTransaction::open('databaserede');
            $conn = TTransaction::get();

            $sql = 'SELECT `id`, `local`, `IP`, `porta_de_acesso`, `usuario`, `observacao`
                    FROM `pontos-de-rede`';

            $parametros = [];

            if ($busca !== '')
            {
                $sql .= ' WHERE `local` LIKE ?
                            OR `IP` LIKE ?
                            OR `porta_de_acesso` LIKE ?
                            OR `usuario` LIKE ?
                            OR `observacao` LIKE ?';

                $termo = '%' . $busca . '%';
                $parametros = [$termo, $termo, $termo, $termo, $termo];
            }

            $sql .= ' ORDER BY `id` ASC';

            $stmt = $conn->prepare($sql);
            $stmt->execute($parametros);
            $registros = $stmt->fetchAll(PDO::FETCH_OBJ);

            $posicao = 1;
            foreach ($registros as $registro)
            {
                $registro->display_index = $posicao;
                $this->gradeDados->addItem($registro);
                $posicao++;
            }

            $idConsulta = !empty($param['lookup_id']) ? (int) $param['lookup_id'] : 0;
            $this->renderizarResultadoConsulta($conn, $idConsulta);

            TTransaction::close();

            $this->formulario->setData((object) ['busca' => $busca]);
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
        $filtros = TSession::getValue(self::SESSAO_FILTRO);
        $busca = trim((string) ($filtros->busca ?? ''));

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

        $filtros = TSession::getValue(self::SESSAO_FILTRO);
        return trim((string) ($filtros->busca ?? ''));
    }

    private function renderizarResultadoConsulta(PDO $conn, $idConsulta)
    {
        $this->conteudoResultado->clearChildren();

        if ($idConsulta <= 0)
        {
            $this->conteudoResultado->class = 'internet-lookup-empty';
            $this->conteudoResultado->add('Clique em "Localizar" em um ponto para consultar a localização aproximada do IP.');
            return;
        }

        $ponto = $this->buscarPontoPorId($conn, $idConsulta);

        if (!$ponto)
        {
            throw new Exception('Ponto de internet não encontrado para consulta.');
        }

        $geolocalizacao = $this->consultarGeolocalizacaoPorIp((string) $ponto['IP']);
        $urlMapa = $this->montarUrlMapa((float) $geolocalizacao['latitude'], (float) $geolocalizacao['longitude']);

        $conteiner = new TElement('div');
        $conteiner->class = 'internet-lookup-card';

        $resumo = new TElement('div');
        $resumo->class = 'internet-lookup-summary';

        $titulo = new TElement('h3');
        $titulo->class = 'internet-lookup-title';
        $titulo->add($this->escapar((string) $ponto['local']));

        $subtitulo = new TElement('p');
        $subtitulo->class = 'internet-lookup-subtitle';
        $subtitulo->add('Resultado aproximado para o IP ' . $this->escapar((string) $ponto['IP']) . '.');

        $grade = new TElement('div');
        $grade->class = 'internet-lookup-grid';
        $grade->add($this->montarItemInfo('IP consultado', $ponto['IP']));
        $grade->add($this->montarItemInfo('Cidade', $geolocalizacao['city'] ?? '-'));
        $grade->add($this->montarItemInfo('Região', $geolocalizacao['region'] ?? '-'));
        $grade->add($this->montarItemInfo('País', $geolocalizacao['country'] ?? '-'));
        $grade->add($this->montarItemInfo('CEP', $geolocalizacao['postal'] ?? '-'));
        $grade->add($this->montarItemInfo('Continente', $geolocalizacao['continent'] ?? '-'));
        $grade->add($this->montarItemInfo('Fuso horário', $geolocalizacao['timezone']['id'] ?? ($geolocalizacao['timezone'] ?? '-')));
        $grade->add($this->montarItemInfo('Latitude / Longitude', $geolocalizacao['latitude'] . ', ' . $geolocalizacao['longitude'], true));
        $grade->add($this->montarItemInfo('Organizacao / ASN', trim(($geolocalizacao['connection']['org'] ?? '-') . ' / ' . ($geolocalizacao['connection']['asn'] ?? '-')), true));

        $observacao = new TElement('div');
        $observacao->class = 'internet-lookup-note';
        $observacao->add('A localização por IP é aproximada e normalmente aponta para a cidade, região ou provedor, não para o endereço exato.');

        $resumo->add($titulo);
        $resumo->add($subtitulo);
        $resumo->add($grade);
        $resumo->add($observacao);

        $mapa = new TElement('div');
        $mapa->class = 'internet-lookup-map';

        $iframe = new TElement('iframe');
        $iframe->src = $urlMapa;
        $iframe->loading = 'lazy';
        $iframe->referrerpolicy = 'no-referrer-when-downgrade';
        $mapa->add($iframe);

        $conteiner->add($resumo);
        $conteiner->add($mapa);

        $this->conteudoResultado->class = '';
        $this->conteudoResultado->add($conteiner);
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
            throw new Exception('O IP informado para este ponto não é publico ou não é válido para consulta externa.');
        }

        $url = 'https://ipwho.is/' . rawurlencode($ip);
        $resposta = $this->requisicaoHttpGet($url);

        if ($resposta === '')
        {
            throw new Exception('Não foi possivel consultar a geolocalização do IP no momento.');
        }

        $dados = json_decode($resposta, true);

        if (!is_array($dados))
        {
            throw new Exception('A resposta da consulta de geolocalização veio inválida.');
        }

        if (isset($dados['success']) && $dados['success'] === false)
        {
            $motivo = !empty($dados['message']) ? $dados['message'] : 'Erro desconhecido';
            throw new Exception('Falha ao consultar o IP: ' . $motivo);
        }

        if (!isset($dados['latitude'], $dados['longitude']))
        {
            throw new Exception('A API não retornou latitude e longitude para este IP.');
        }

        return $dados;
    }

    private function requisicaoHttpGet($url)
    {
        if (function_exists('curl_init'))
        {
            [$resposta, $codigoHttp, $erro] = $this->executarRequisicaoCurl($url, true);

            if ($resposta === false && $erro)
            {
                [$resposta, $codigoHttp, $erro] = $this->executarRequisicaoCurl($url, false);
            }

            if ($resposta !== false && $codigoHttp >= 200 && $codigoHttp < 300)
            {
                return (string) $resposta;
            }

            if ($erro !== '')
            {
                throw new Exception('Erro de conexão ao consultar geolocalização: ' . $erro);
            }
        }

        $contexto = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 12,
                'header' => "User-Agent: Gerenciador-de-chamados/1.0\r\n",
            ],
        ]);

        $resposta = @file_get_contents($url, false, $contexto);

        return $resposta !== false ? (string) $resposta : '';
    }

    private function executarRequisicaoCurl($url, $verificarSsl)
    {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 12);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, $verificarSsl);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, $verificarSsl ? 2 : 0);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Gerenciador-de-chamados/1.0');

        $resposta = curl_exec($ch);
        $codigoHttp = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $erro = curl_error($ch);
        curl_close($ch);

        return [$resposta, $codigoHttp, $erro];
    }

    private function montarUrlMapa($latitude, $longitude)
    {
        $delta = 0.18;
        $esquerda = $longitude - $delta;
        $direita = $longitude + $delta;
        $baixo = $latitude - $delta;
        $cima = $latitude + $delta;

        return 'https://www.openstreetmap.org/export/embed.html?bbox='
            . rawurlencode($esquerda . ',' . $baixo . ',' . $direita . ',' . $cima)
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

    private static function obterCssConsultaPontos()
    {
        $arquivo = 'app/resources/internet-points-consult.css';

        if (file_exists($arquivo))
        {
            return file_get_contents($arquivo);
        }

        return '';
    }
}
?>
