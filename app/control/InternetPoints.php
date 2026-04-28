<?php

use Adianti\Core\AdiantiCoreApplication;
use Adianti\Control\TAction;
use Adianti\Control\TPage;
use Adianti\Control\TWindow;
use Adianti\Database\TTransaction;
use Adianti\Widget\Base\TElement;
use Adianti\Widget\Container\TPanelGroup;
use Adianti\Widget\Container\TVBox;
use Adianti\Widget\Dialog\TMessage;
use Adianti\Widget\Dialog\TQuestion;
use Adianti\Widget\Dialog\TToast;
use Adianti\Widget\Form\TButton;
use Adianti\Widget\Form\TEntry;
use Adianti\Widget\Form\TForm;
use Adianti\Widget\Form\THidden;
use Adianti\Widget\Form\TLabel;
use Adianti\Widget\Form\TPassword;
use Adianti\Widget\Form\TText;
use Adianti\Widget\Base\TScript;
use Adianti\Wrapper\BootstrapFormBuilder;

class InternetPoints extends TPage
{
    private $conteiner;

    public function __construct()
    {
        parent::__construct();

        $botaoNovo = new TButton('novoponto');
        $botaoNovo->setAction(new TAction([$this, 'abrirFormularioPonto']), '+ Novo Ponto');
        $botaoNovo->class = 'btn btn-primary btn-3d-glow';
        $botaoNovo->style = 'height: 37px;';

        $botaoConsultar = new TButton('consultarpontos');
        $botaoConsultar->setAction(new TAction(['InternetPointsConsult', 'aoRecarregar']), 'Consultar Ponto');
        $botaoConsultar->class = 'btn btn-default btn-3d-glow';
        $botaoConsultar->style = 'height: 37px; margin-left: 8px;';

        $formularioBotoes = new TForm('form_internet_points_header');
        $formularioBotoes->style = 'margin: 0; padding-top: 5px;';
        $formularioBotoes->setFields([$botaoNovo, $botaoConsultar]);
        $formularioBotoes->add($botaoNovo);
        $formularioBotoes->add($botaoConsultar);

        $painel = new TPanelGroup('Pontos de Internet');
        $painel->class = 'panel internet-header-custom';
        $painel->addHeaderWidget($formularioBotoes);
        $painel->add($this->montarListaCartoes());

        $this->conteiner = new TVBox;
        $this->conteiner->style = 'width: 100%';
        $this->conteiner->add($painel);

        parent::add($this->conteiner);
    }

    public static function abrirFormularioPonto($param = null)
    {
        $janela = TWindow::create('Novo Ponto de Internet', 0.82, 0.68);
        $janela->setMinWidth(0.92, 820);

        $conteudo = new TElement('div');
        $conteudo->style = 'padding: 20px;';

        $estilo = new TElement('style');
        $estilo->add(self::obterCssPontosInternet());

        $formulario = new BootstrapFormBuilder('form_novo_ponto_internet');
        $formulario->setProperty('class', 'card panel noborder internet-points-form');

        $id = new THidden('id');
        $local = new TEntry('local');
        $ipReal = new TEntry('ip_real');
        $portaAcesso = new TEntry('porta_acesso');
        $usuario = new TEntry('usuario');
        $senha = new TPassword('senha');
        $observacoes = new TText('observacoes');

        $local->setSize('100%');
        $ipReal->setSize('100%');
        $portaAcesso->setSize('100%');
        $usuario->setSize('100%');
        $senha->setSize('100%');
        $observacoes->setSize('100%', 120);

        $ipReal->setProperty('maxlength', '15');
        $ipReal->setProperty('inputmode', 'decimal');
        $ipReal->setProperty('pattern', '^(?:[0-9]{1,3}\.){3}[0-9]{1,3}$');

        $portaAcesso->setProperty('maxlength', '5');
        $portaAcesso->setProperty('inputmode', 'numeric');
        $portaAcesso->setProperty('pattern', '[0-9]{1,5}');

        $local->disableAutoComplete();
        $ipReal->disableAutoComplete();
        $portaAcesso->disableAutoComplete();
        $usuario->disableAutoComplete();

        $local->placeholder = 'Ex: Recepcao, Filial sul...';
        $ipReal->placeholder = '000.111.222.333';
        $portaAcesso->placeholder = '65';
        $usuario->placeholder = 'usuario@provedor.com.br';
        $observacoes->placeholder = 'Informacoes adicionais';

        $formulario->addFields([$id]);
        $formulario->addFields([new TLabel('Local')]);
        $linhaLocal = $formulario->addFields([$local]);
        $linhaLocal->layout = ['col-sm-12'];

        $linhaLabels = $formulario->addFields(
            [new TLabel('IP real')],
            [new TLabel('Porta de acesso')]
        );
        $linhaLabels->layout = ['col-sm-6', 'col-sm-6'];

        $linhaDados = $formulario->addFields([$ipReal], [$portaAcesso]);
        $linhaDados->layout = ['col-sm-6', 'col-sm-6'];

        $linhaAuthLabels = $formulario->addFields(
            [new TLabel('Usuario')],
            [new TLabel('Senha')]
        );
        $linhaAuthLabels->layout = ['col-sm-6', 'col-sm-6'];

        $linhaAuth = $formulario->addFields([$usuario], [$senha]);
        $linhaAuth->layout = ['col-sm-6', 'col-sm-6'];

        $formulario->addFields([new TLabel('Observacoes')]);
        $linhaObs = $formulario->addFields([$observacoes]);
        $linhaObs->layout = ['col-sm-12'];

        $botaoSalvar = $formulario->addAction('Salvar', new TAction([__CLASS__, 'aoSalvarPonto']), 'fa:save');
        $botaoSalvar->class = 'btn btn-primary btn-3d-glow';

        $botaoCancelar = $formulario->addAction('Cancelar', new TAction([__CLASS__, 'aoCancelarPonto']), 'fa:times');
        $botaoCancelar->class = 'btn btn-primary btn-3d-glow';

        if (!empty($param['id']))
        {
            try
            {
                TTransaction::open('databaserede');
                $conn = TTransaction::get();
                $stmt = $conn->prepare('SELECT `id`, `local`, `IP`, `porta_de_acesso`, `usuario`, `senha`, `observacao`
                                        FROM `pontos-de-rede`
                                        WHERE `id` = ?');
                $stmt->execute([(int) $param['id']]);
                $registro = $stmt->fetch(PDO::FETCH_ASSOC);
                TTransaction::close();

                if ($registro)
                {
                    $dadosFormulario = new stdClass;
                    $dadosFormulario->id = $registro['id'];
                    $dadosFormulario->local = $registro['local'];
                    $dadosFormulario->ip_real = $registro['IP'];
                    $dadosFormulario->porta_acesso = $registro['porta_de_acesso'];
                    $dadosFormulario->usuario = $registro['usuario'];
                    $dadosFormulario->senha = $registro['senha'];
                    $dadosFormulario->observacoes = $registro['observacao'];
                    $formulario->setData($dadosFormulario);
                }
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
        else
        {
            $ipDetectado = self::resolverIpAcesso();
            $portaDetectada = self::resolverPortaAcesso();

            if ($ipDetectado !== '')
            {
                $ipReal->setValue($ipDetectado);
            }

            if ($portaDetectada !== '')
            {
                $portaAcesso->setValue($portaDetectada);
            }

            $dadosFormulario = new stdClass;
            $dadosFormulario->ip_real = $ipDetectado;
            $dadosFormulario->porta_acesso = $portaDetectada;
            $formulario->setData($dadosFormulario);
        }

        $ipServidor = filter_var($_SERVER['SERVER_ADDR'] ?? '', FILTER_VALIDATE_IP) ? $_SERVER['SERVER_ADDR'] : '';
        $portaServidor = preg_replace('/\D/', '', (string) ($_SERVER['SERVER_PORT'] ?? ''));

        TScript::create("
            (function() {
                function preencherIpEPortaAutomaticamente() {
                    var campoIp = document.querySelector('input[name=\"ip_real\"]');
                    var campoPorta = document.querySelector('input[name=\"porta_acesso\"]');
                    var campoId = document.querySelector('input[name=\"id\"]');

                    if (!campoIp || !campoPorta) {
                        return;
                    }

                    if (campoId && campoId.value) {
                        return;
                    }

                    var host = window.location.hostname || '';
                    var portaAtual = window.location.port || '';
                    var fallbackIp = " . json_encode($ipServidor) . ";
                    var fallbackPort = " . json_encode($portaServidor) . ";
                    var ipv4Pattern = /^(?:\\d{1,3}\\.){3}\\d{1,3}$/;

                    if (!campoIp.value) {
                        if (ipv4Pattern.test(host)) {
                            campoIp.value = host;
                        } else if (fallbackIp && ipv4Pattern.test(fallbackIp)) {
                            campoIp.value = fallbackIp;
                        }

                        if (typeof $(campoIp).trigger === 'function') {
                            $(campoIp).trigger('change');
                        }
                    }

                    if (!campoPorta.value) {
                        if (portaAtual) {
                            campoPorta.value = portaAtual;
                        } else if (fallbackPort) {
                            campoPorta.value = fallbackPort;
                        } else {
                            campoPorta.value = window.location.protocol === 'https:' ? '443' : '80';
                        }
                    }

                    if (!campoId || !campoId.value) {
                        fetch('https://api.ipify.org?format=json')
                            .then(function(response) {
                                if (!response.ok) {
                                    throw new Error('Falha ao consultar ipify');
                                }

                                return response.json();
                            })
                            .then(function(data) {
                                if (data && data.ip && ipv4Pattern.test(data.ip)) {
                                    campoIp.value = data.ip;

                                    if (typeof $(campoIp).trigger === 'function') {
                                        $(campoIp).trigger('change');
                                    }
                                }
                            })
                            .catch(function() {
                            });
                    }
                }

                setTimeout(preencherIpEPortaAutomaticamente, 150);
            })();
        ", true, 1);

        $conteudo->add($estilo);
        $conteudo->add($formulario);

        $janela->add($conteudo);
        $janela->show();
    }

    public static function aoSalvarPonto($param = null)
    {
        try
        {
            $id = !empty($param['id']) ? (int) $param['id'] : 0;
            $local = trim((string) ($param['local'] ?? ''));
            $ipReal = trim((string) ($param['ip_real'] ?? ''));
            $portaAcesso = trim((string) ($param['porta_acesso'] ?? ''));
            $usuario = trim((string) ($param['usuario'] ?? ''));
            $senha = trim((string) ($param['senha'] ?? ''));
            $observacoes = trim((string) ($param['observacoes'] ?? ''));

            if ($local === '' || $ipReal === '' || $portaAcesso === '')
            {
                throw new Exception('Preencha os campos obrigatorios: Local, IP real e Porta de acesso.');
            }

            TTransaction::open('databaserede');

            $conn = TTransaction::get();
            if ($id > 0)
            {
                $sql = 'UPDATE `pontos-de-rede`
                        SET `local` = ?, `IP` = ?, `porta_de_acesso` = ?, `MAC_do_IP_real` = ?, `usuario` = ?, `senha` = ?, `observacao` = ?
                        WHERE `id` = ?';
                $stmt = $conn->prepare($sql);
                $stmt->execute([
                    $local,
                    $ipReal,
                    $portaAcesso,
                    '',
                    $usuario,
                    $senha,
                    $observacoes,
                    $id,
                ]);
            }
            else
            {
                $proximoId = (int) self::buscarProximoIdDisponivel($conn);

                $sql = 'INSERT INTO `pontos-de-rede` (`id`, `local`, `IP`, `porta_de_acesso`, `MAC_do_IP_real`, `usuario`, `senha`, `observacao`)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?)';
                $stmt = $conn->prepare($sql);
                $stmt->execute([
                    $proximoId,
                    $local,
                    $ipReal,
                    $portaAcesso,
                    '',
                    $usuario,
                    $senha,
                    $observacoes,
                ]);
            }

            TTransaction::close();

            TToast::show('success', $id > 0 ? 'Ponto de internet atualizado com sucesso.' : 'Ponto de internet salvo com sucesso.', 'top right', 'far:check-circle');
            TWindow::closeWindow();
            AdiantiCoreApplication::loadPage(__CLASS__, '', ['register_state' => 'false']);
        }
        catch (Exception $e)
        {
            if (TTransaction::get())
            {
                TTransaction::rollback();
            }

            TForm::sendData('form_novo_ponto_internet', (object) $param);
            new TMessage('error', $e->getMessage());
        }
    }

    public static function aoCancelarPonto($param = null)
    {
        TWindow::closeWindow();
    }

    public static function aoConfirmarExclusao($param = null)
    {
        $id = (int) ($param['id'] ?? 0);

        if ($id <= 0)
        {
            new TMessage('error', 'Ponto de internet invalido para exclusao.');
            return;
        }

        $actionSim = new TAction([__CLASS__, 'aoExcluirPonto']);
        $actionSim->setParameter('id', $id);

        new TQuestion('Você tem certeza que deseja apagar este ponto de internet?', $actionSim);
    }

    public static function aoExcluirPonto($param = null)
    {
        try
        {
            $id = (int) ($param['id'] ?? 0);

            if ($id <= 0)
            {
                throw new Exception('Ponto de internet inválido para exclusão.');
            }

            TTransaction::open('databaserede');
            $conn = TTransaction::get();

            $stmt = $conn->prepare('DELETE FROM `pontos-de-rede` WHERE `id` = ?');
            $stmt->execute([$id]);

            TTransaction::close();

            TToast::show('success', 'Ponto de internet apagado com sucesso.', 'top right', 'far:check-circle');
            AdiantiCoreApplication::loadPage(__CLASS__, '', ['register_state' => 'false']);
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

    public static function aoRecarregar($param = null)
    {
        AdiantiCoreApplication::loadPage(__CLASS__);
    }

    private static function buscarProximoIdDisponivel(PDO $conn)
    {
        $sql = 'SELECT COALESCE(MIN(t1.id) + 1, 1) AS proximo_id
                FROM `pontos-de-rede` t1
                LEFT JOIN `pontos-de-rede` t2 ON t2.id = t1.id + 1
                WHERE t2.id IS NULL';

        $proximoId = (int) $conn->query($sql)->fetchColumn();

        return $proximoId > 0 ? $proximoId : 1;
    }

    private static function resolverIpAcesso()
    {
        $candidates = [
            $_SERVER['HTTP_HOST'] ?? '',
            $_SERVER['SERVER_NAME'] ?? '',
            $_SERVER['REMOTE_ADDR'] ?? '',
            $_SERVER['SERVER_ADDR'] ?? '',
            $_SERVER['LOCAL_ADDR'] ?? '',
            gethostname(),
        ];

        foreach ($candidates as $candidate)
        {
            $candidate = trim((string) $candidate);

            if ($candidate === '')
            {
                continue;
            }

            $candidate = preg_replace('/:\d+$/', '', $candidate);

            if (filter_var($candidate, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4))
            {
                return $candidate;
            }

            if (strcasecmp($candidate, 'localhost') !== 0)
            {
                $resolved = gethostbyname($candidate);

                if ($resolved !== $candidate && filter_var($resolved, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4))
                {
                    return $resolved;
                }
            }
        }

        return '';
    }

    private static function resolverPortaAcesso()
    {
        $port = preg_replace('/\D/', '', (string) ($_SERVER['SERVER_PORT'] ?? ''));

        if ($port !== '')
        {
            return $port;
        }

        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        if (preg_match('/:(\d+)$/', $host, $matches))
        {
            return $matches[1];
        }

        $https = strtolower((string) ($_SERVER['HTTPS'] ?? ''));
        return $https === 'on' || $https === '1' ? '443' : '80';
    }

    private function montarListaCartoes()
    {
        $conteiner = new TElement('div');
        $conteiner->style = 'padding: 12px 15px 18px 15px;';

        $estilo = new TElement('style');
        $estilo->add(self::obterCssPontosInternet());

        $script = new TElement('script');
        $script->add("
            $(document)
                .off('mousemove.internetPoints mouseleave.internetPoints click.internetPoints', '.internet-point-card')
                .on('mousemove.internetPoints', '.internet-point-card', function(e) {
                let card = $(this);
                let board = this.getBoundingClientRect();

                let mouseX = e.clientX - board.left;
                let mouseY = e.clientY - board.top;
                let tiltX = (board.height / 2 - mouseY) / 25;
                let tiltY = (mouseX - board.width / 2) / 25;

                card.css({
                    '--tilt-x': tiltX + 'deg',
                    '--tilt-y': tiltY + 'deg',
                    '--card-scale': '1.02'
                });
                })
                .on('mouseleave.internetPoints', '.internet-point-card', function() {
                $(this).css({
                    '--tilt-x': '0deg',
                    '--tilt-y': '0deg',
                    '--card-scale': '1'
                });
                })
                .on('click.internetPoints', '.internet-point-card', function(e) {
                if ($(e.target).closest('.btn-edit-card, .internet-point-password').length) {
                    return;
                }

                $(this).toggleClass('is-flipped');
                });
        ");

        $conteiner->add($script);
        $conteiner->add($estilo);

        $grade = new TElement('div');
        $grade->class = 'internet-points-grid';

        try
        {
            TTransaction::open('databaserede');
            $conn = TTransaction::get();
            $stmt = $conn->query('SELECT `id`, `local`, `IP`, `porta_de_acesso`, `usuario`, `senha`, `observacao`
                                FROM `pontos-de-rede`
                                ORDER BY `id` ASC');
            $registros = $stmt->fetchAll(PDO::FETCH_ASSOC);
            TTransaction::close();
        }
        catch (Exception $e)
        {
            if (TTransaction::get())
            {
                TTransaction::rollback();
            }

            $erro = new TElement('div');
            $erro->class = 'internet-point-empty';
            $erro->add('Não foi possivel carregar os pontos de internet: ' . $this->escapar((string) $e->getMessage()));
            $conteiner->add($erro);
            return $conteiner;
        }

        if (empty($registros))
        {
            $vazio = new TElement('div');
            $vazio->class = 'internet-point-empty';
            $vazio->add('Nenhum ponto de internet cadastrado ainda.');
            $conteiner->add($vazio);
            return $conteiner;
        }

        $posicao = 1;
        foreach ($registros as $registro)
        {
            $registro['display_index'] = $posicao;
            $grade->add($this->montarCartao($registro));
            $posicao++;
        }

        $conteiner->add($grade);
        return $conteiner;
    }

    private function montarCartao(array $registro)
    {
        $cartao = new TElement('div');
        $cartao->class = 'internet-point-card';

        $estrutura = new TElement('div');
        $estrutura->class = 'internet-point-card-shell';

        $frente = new TElement('div');
        $frente->class = 'internet-point-card-face internet-point-card-front';

        $cabecalhoFrente = new TElement('div');
        $cabecalhoFrente->class = 'internet-point-card-header';

        $cabecalhoFrentePrincipal = new TElement('div');
        $cabecalhoFrentePrincipal->class = 'internet-point-card-header-main';

        $tituloFrente = new TElement('h3');
        $tituloFrente->class = 'internet-point-card-title';
        $tituloFrente->add($this->escapar((string) ($registro['local'] ?? 'Sem local')));

        $acoesFrente = new TElement('div');
        $acoesFrente->class = 'internet-point-card-actions';

        $etiquetaFrente = new TElement('span');
        $etiquetaFrente->class = 'internet-point-card-id';
        $etiquetaFrente->add('#' . (int) ($registro['display_index'] ?? $registro['id'] ?? 0));

        $acaoEditar = new TAction([__CLASS__, 'abrirFormularioPonto']);
        $acaoEditar->setParameter('id', (int) ($registro['id'] ?? 0));

        $linkEditarFrente = new TElement('a');
        $linkEditarFrente->href = 'javascript:void(0)';
        $linkEditarFrente->onclick = "event.stopPropagation(); __adianti_load_page('index.php?" . $acaoEditar->serialize(FALSE) . "')";
        $linkEditarFrente->title = 'Editar';
        $linkEditarFrente->class = 'btn-edit-card';

        $iconeEditarFrente = new TElement('i');
        $iconeEditarFrente->class = 'fas fa-pen';
        $linkEditarFrente->add($iconeEditarFrente);

        $acaoExcluir = new TAction([__CLASS__, 'aoConfirmarExclusao']);
        $acaoExcluir->setParameter('id', (int) ($registro['id'] ?? 0));

        $linkExcluirFrente = new TElement('a');
        $linkExcluirFrente->href = 'javascript:void(0)';
        $linkExcluirFrente->onclick = "event.stopPropagation(); __adianti_load_page('index.php?" . $acaoExcluir->serialize(FALSE) . "')";
        $linkExcluirFrente->title = 'Apagar';
        $linkExcluirFrente->class = 'btn-edit-card btn-delete-card';

        $iconeExcluirFrente = new TElement('i');
        $iconeExcluirFrente->class = 'fas fa-trash';
        $linkExcluirFrente->add($iconeExcluirFrente);

        $acoesFrente->add($etiquetaFrente);
        $acoesFrente->add($linkEditarFrente);
        $acoesFrente->add($linkExcluirFrente);
        $cabecalhoFrentePrincipal->add($tituloFrente);
        $cabecalhoFrentePrincipal->add($acoesFrente);
        $cabecalhoFrente->add($cabecalhoFrentePrincipal);

        $corpoFrente = new TElement('div');
        $corpoFrente->class = 'internet-point-card-front-body';

        $resumoFrente = new TElement('div');
        $resumoFrente->class = 'internet-point-card-front-lead';
        $resumoFrente->add($this->escapar((string) ($registro['IP'] ?? '-')));

        $metaFrente = new TElement('div');
        $metaFrente->class = 'internet-point-card-front-meta';
        $metaFrente->add($this->montarResumoCartao('Porta', $registro['porta_de_acesso'] ?? ''));
        $metaFrente->add($this->montarResumoCartao('Usuario', $registro['usuario'] ?? ''));

        $dicaFrente = new TElement('div');
        $dicaFrente->class = 'internet-point-card-flip-hint';
        $dicaFrente->add('Clique para ver detalhes');

        $corpoFrente->add($resumoFrente);
        $corpoFrente->add($metaFrente);
        $corpoFrente->add($dicaFrente);
        $frente->add($cabecalhoFrente);
        $frente->add($corpoFrente);

        $verso = new TElement('div');
        $verso->class = 'internet-point-card-face internet-point-card-back';

        $cabecalhoVerso = new TElement('div');
        $cabecalhoVerso->class = 'internet-point-card-header';

        $cabecalhoVersoPrincipal = new TElement('div');
        $cabecalhoVersoPrincipal->class = 'internet-point-card-header-main';

        $tituloVerso = new TElement('h3');
        $tituloVerso->class = 'internet-point-card-title';
        $tituloVerso->add($this->escapar((string) ($registro['local'] ?? 'Sem local')));

        $acoesVerso = new TElement('div');
        $acoesVerso->class = 'internet-point-card-actions';

        $etiquetaVerso = new TElement('span');
        $etiquetaVerso->class = 'internet-point-card-id';
        $etiquetaVerso->add('#' . (int) ($registro['display_index'] ?? $registro['id'] ?? 0));

        $linkEditarVerso = new TElement('a');
        $linkEditarVerso->href = 'javascript:void(0)';
        $linkEditarVerso->onclick = "event.stopPropagation(); __adianti_load_page('index.php?" . $acaoEditar->serialize(FALSE) . "')";
        $linkEditarVerso->title = 'Editar';
        $linkEditarVerso->class = 'btn-edit-card';

        $iconeEditarVerso = new TElement('i');
        $iconeEditarVerso->class = 'fas fa-pen';
        $linkEditarVerso->add($iconeEditarVerso);

        $linkExcluirVerso = new TElement('a');
        $linkExcluirVerso->href = 'javascript:void(0)';
        $linkExcluirVerso->onclick = "event.stopPropagation(); __adianti_load_page('index.php?" . $acaoExcluir->serialize(FALSE) . "')";
        $linkExcluirVerso->title = 'Apagar';
        $linkExcluirVerso->class = 'btn-edit-card btn-delete-card';

        $iconeExcluirVerso = new TElement('i');
        $iconeExcluirVerso->class = 'fas fa-trash';
        $linkExcluirVerso->add($iconeExcluirVerso);

        $acoesVerso->add($etiquetaVerso);
        $acoesVerso->add($linkEditarVerso);
        $acoesVerso->add($linkExcluirVerso);
        $cabecalhoVersoPrincipal->add($tituloVerso);
        $cabecalhoVersoPrincipal->add($acoesVerso);
        $cabecalhoVerso->add($cabecalhoVersoPrincipal);

        $grade = new TElement('div');
        $grade->class = 'internet-point-card-grid';
        $grade->add($this->montarCampoCartao('IP real', $registro['IP'] ?? ''));
        $grade->add($this->montarCampoCartao('Porta', $registro['porta_de_acesso'] ?? ''));
        $grade->add($this->montarCampoCartao('Usuario', $registro['usuario'] ?? '', false, 'fas fa-user'));
        $grade->add($this->montarCampoSenha('Senha', $registro['senha'] ?? ''));
        $grade->add($this->montarCampoCartao('Observações', $registro['observacao'] ?? '', true));

        $dicaVerso = new TElement('div');
        $dicaVerso->class = 'internet-point-card-flip-hint';
        $dicaVerso->add('Clique para voltar');

        $verso->add($cabecalhoVerso);
        $verso->add($grade);
        $verso->add($dicaVerso);

        $estrutura->add($frente);
        $estrutura->add($verso);
        $cartao->add($estrutura);

        return $cartao;
    }

    private function montarResumoCartao($label, $value)
    {
        $item = new TElement('div');
        $item->class = 'internet-point-card-summary';

        $titulo = new TElement('span');
        $titulo->class = 'internet-point-card-summary-label';
        $titulo->add($label);

        $conteudo = new TElement('strong');
        $conteudo->class = 'internet-point-card-summary-value';
        $conteudo->add($this->escapar(trim((string) $value) !== '' ? (string) $value : '-'));

        $item->add($titulo);
        $item->add($conteudo);

        return $item;
    }

    private function montarCampoCartao($label, $value, $full = false, $icon = null)
    {
        $campo = new TElement('div');
        $campo->class = $full ? 'internet-point-card-field full' : 'internet-point-card-field';

        $titulo = new TElement('span');
        $titulo->class = 'internet-point-card-label';
        $titulo->add($label);

        $conteudo = new TElement('div');
        $conteudo->class = $icon ? 'internet-point-card-value with-icon' : 'internet-point-card-value';

        if ($icon)
        {
            $icone = new TElement('i');
            $icone->class = 'internet-point-card-value-icon ' . $icon;
            $conteudo->add($icone);
        }

        $texto = new TElement('span');
        $texto->add($this->escapar(trim((string) $value) !== '' ? (string) $value : '-'));
        $conteudo->add($texto);

        $campo->add($titulo);
        $campo->add($conteudo);

        return $campo;
    }

    private function montarCampoSenha($label, $value)
    {
        $senha = (string) $value;
        $oculta = $senha !== '' ? str_repeat('*', max(6, strlen($senha))) : '-';

        $campo = new TElement('div');
        $campo->class = 'internet-point-card-field';

        $titulo = new TElement('span');
        $titulo->class = 'internet-point-card-label';
        $titulo->add($label);

        $conteudo = new TElement('div');
        $conteudo->class = 'internet-point-card-value with-icon internet-point-password';
        $conteudo->setProperty('data-hidden', $this->escapar($oculta));
        $conteudo->setProperty('data-visible', $this->escapar($senha !== '' ? $senha : '-'));
        $conteudo->setProperty('data-state', 'hidden');
        $conteudo->setProperty('onclick', "event.stopPropagation(); var text=this.querySelector('span'); if(this.dataset.state==='hidden'){this.dataset.state='visible'; text.textContent=this.dataset.visible;}else{this.dataset.state='hidden'; text.textContent=this.dataset.hidden;}");

        $icone = new TElement('i');
        $icone->class = 'internet-point-card-value-icon fas fa-key';

        $texto = new TElement('span');
        $texto->add($this->escapar($oculta));

        $conteudo->add($icone);
        $conteudo->add($texto);

        $campo->add($titulo);
        $campo->add($conteudo);

        return $campo;
    }

    private function escapar($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    private static function obterCssPontosInternet()
    {
        $arquivo = 'app/resources/internet-points.css';

        if (file_exists($arquivo))
        {
            return file_get_contents($arquivo);
        }

        return '';
    }
}
?>
