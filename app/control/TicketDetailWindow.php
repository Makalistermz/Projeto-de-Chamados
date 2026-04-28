<?php

use Adianti\Control\TAction;
use Adianti\Core\AdiantiCoreApplication;
use Adianti\Database\TCriteria;
use Adianti\Database\TFilter;
use Adianti\Database\TRepository;
use Adianti\Database\TTransaction;
use Adianti\Registry\TSession;
use Adianti\Widget\Dialog\TMessage;
use Adianti\Widget\Container\TVBox;
use Adianti\Widget\Base\TElement;
use Adianti\Control\TWindow;
use Adianti\Wrapper\BootstrapFormBuilder;
use Adianti\Widget\Form\TForm;
use Adianti\Widget\Form\TFieldList;
use Adianti\Widget\Form\THidden;
use Adianti\Widget\Form\TEntry;
use Adianti\Widget\Form\TText;
use Adianti\Widget\Form\TMultiFile;
use Adianti\Widget\Form\TLabel;
use Adianti\Validator\TRequiredValidator;
use Adianti\Widget\Form\TCombo;

class TicketDetailWindow extends TWindow
{
    const UPLOAD_DIR = 'app/images/chamados';
    private const ITENS_PREDEFINIDOS = [
        'Notebook',
        'PC',
        'Nobreak',
        'Mouse',
        'Teclado',
        'Monitor',
        'Gabinete',
        'Fonte',
        'Memoria RAM',
        'SSD',
        'HD',
        'Processador',
        'Placa Mãe',
    ];

    private $form;
    private $itens_lista;

    private function garantirCamposChamado($conexao)
    {
        $driver = $conexao->getAttribute(PDO::ATTR_DRIVER_NAME);

        if ($driver === 'mysql')
        {
            $colunas = $conexao->query("SHOW COLUMNS FROM chamados")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('nome_item', $colunas))
            {
                $conexao->exec("ALTER TABLE chamados ADD COLUMN nome_item VARCHAR(255) NULL");
            }
            if (!in_array('quantidade_item', $colunas))
            {
                $conexao->exec("ALTER TABLE chamados ADD COLUMN quantidade_item INT NOT NULL DEFAULT 1");
            }
        }
        else if ($driver === 'sqlite')
        {
            $colunas = $conexao->query("PRAGMA table_info(chamados)")->fetchAll(PDO::FETCH_ASSOC);
            $nomes_colunas = array_column($colunas, 'name');
            if (!in_array('nome_item', $nomes_colunas))
            {
                $conexao->exec("ALTER TABLE chamados ADD COLUMN nome_item VARCHAR(255)");
            }
            if (!in_array('quantidade_item', $nomes_colunas))
            {
                $conexao->exec("ALTER TABLE chamados ADD COLUMN quantidade_item INTEGER NOT NULL DEFAULT 1");
            }
        }
    }

    private function normalizarItensChamado($nomes_brutos, $quantidades_brutas, $modo_tolerante = false)
    {
        $nomes = $this->normalizarListaItens($nomes_brutos);
        $quantidades = $this->normalizarListaQuantidades($quantidades_brutas);
        $total = max(count($nomes), count($quantidades));
        $itens = [];

        for ($i = 0; $i < $total; $i++)
        {
            $nome_item = trim($this->extrairValorEscalar($nomes[$i] ?? ''));
            $quantidade_bruta = trim($this->extrairValorEscalar($quantidades[$i] ?? ''));

            if ($nome_item === '')
            {
                continue;
            }

            if ($quantidade_bruta === '')
            {
                $quantidade_bruta = '1';
            }

            if (!in_array($nome_item, self::ITENS_PREDEFINIDOS))
            {
                if ($modo_tolerante)
                {
                    continue;
                }

                throw new Exception('Item inválido.');
            }

            if (!preg_match('/^\d+$/', $quantidade_bruta))
            {
                $quantidade_bruta = preg_replace('/\D/', '', $quantidade_bruta);
            }

            if ($quantidade_bruta === '')
            {
                if ($modo_tolerante)
                {
                    $quantidade_bruta = '1';
                }
                else
                {
                    throw new Exception('Quantidade inválida.');
                }
            }

            $quantidade_item = (int) $quantidade_bruta;

            if ($quantidade_item <= 0)
            {
                if ($modo_tolerante)
                {
                    $quantidade_item = 1;
                }
                else
                {
                    throw new Exception('Quantidade inválida.');
                }
            }

            $itens[] = [
                'nome_item' => $nome_item,
                'quantidade_item' => $quantidade_item,
            ];
        }

        return $itens;
    }

    private function normalizarListaItens($valor)
    {
        if (is_array($valor))
        {
            return array_values($valor);
        }

        $texto = trim((string) $valor);
        if ($texto === '')
        {
            return [];
        }

        $decodificado = json_decode($texto, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decodificado))
        {
            return array_values($decodificado);
        }

        return [$texto];
    }

    private function normalizarListaQuantidades($valor)
    {
        if (is_array($valor))
        {
            return array_values($valor);
        }

        $texto = trim((string) $valor);
        if ($texto === '')
        {
            return [];
        }

        $decodificado = json_decode($texto, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decodificado))
        {
            return array_values($decodificado);
        }

        return [$texto];
    }

    private function extrairValorEscalar($valor)
    {
        if (is_array($valor))
        {
            foreach ($valor as $item)
            {
                $extraido = $this->extrairValorEscalar($item);
                if ($extraido !== '')
                {
                    return $extraido;
                }
            }

            return '';
        }

        if (is_object($valor))
        {
            return $this->extrairValorEscalar((array) $valor);
        }

        return trim((string) $valor);
    }

    private function normalizarItensPostados($valor)
    {
        if (!is_array($valor))
        {
            return [];
        }

        $itens = [];

        foreach ($valor as $linha)
        {
            if (is_object($linha))
            {
                $linha = (array) $linha;
            }

            if (!is_array($linha))
            {
                continue;
            }

            $itens[] = [
                'nome_item' => $this->extrairValorEscalar($linha['nome_item'] ?? ''),
                'quantidade_item' => $this->extrairValorEscalar($linha['quantidade_item'] ?? ''),
            ];
        }

        return $this->normalizarItensChamado(array_column($itens, 'nome_item'), array_column($itens, 'quantidade_item'));
    }

    private function resumirItensChamado(array $itens)
    {
        if (empty($itens))
        {
            return '-';
        }

        $linhas = [];
        foreach ($itens as $item)
        {
            $nome_item = $this->h($item['nome_item']);
            $quantidade_item = $this->h($item['quantidade_item']);
            $linhas[] = "<div>{$nome_item} <strong>x{$quantidade_item}</strong></div>";
        }

        return implode('', $linhas);
    }

    private function agregarItensPorNome(array $itens)
    {
        $agregado = [];

        foreach ($itens as $item)
        {
            $nome_item = trim((string) ($item['nome_item'] ?? ''));
            $quantidade_item = (int) ($item['quantidade_item'] ?? 0);

            if ($nome_item === '' || $quantidade_item <= 0)
            {
                continue;
            }

            $agregado[$nome_item] = ($agregado[$nome_item] ?? 0) + $quantidade_item;
        }

        return $agregado;
    }

    private function carregarItemEstoque($nome_item)
    {
        $criterio = new TCriteria;
        $criterio->add(new TFilter('nome_item', '=', $nome_item));
        $criterio->setProperty('limit', 1);

        $itens = (new TRepository('estoque'))->load($criterio);
        if (!$itens)
        {
            $item = new estoque;
            $item->nome_item = $nome_item;
            $item->stock = 0;
            $item->total_saida = 0;
            $item->ultima_vez_adicionado = date('Y-m-d H:i:s');
            $item->store();

            return $item;
        }

        return $itens[0];
    }

    private function sincronizarEstoqueChamado(array $itens_anteriores, array $itens_novos)
    {
        $anteriores = $this->agregarItensPorNome($itens_anteriores);
        $novos = $this->agregarItensPorNome($itens_novos);

        if ($anteriores === $novos)
        {
            return;
        }

        try
        {
            TTransaction::open('estoque');

            $nomes_itens = array_values(array_unique(array_merge(array_keys($anteriores), array_keys($novos))));
            foreach ($nomes_itens as $nome_item)
            {
                $quantidade_anterior = (int) ($anteriores[$nome_item] ?? 0);
                $quantidade_nova = (int) ($novos[$nome_item] ?? 0);
                $delta = $quantidade_nova - $quantidade_anterior;

                if ($delta === 0)
                {
                    continue;
                }

                $item = $this->carregarItemEstoque($nome_item);
                $estoque_atual = (int) ($item->stock ?? 0);
                $total_saida_atual = (int) ($item->total_saida ?? 0);

                if ($delta > 0)
                {
                    if ($delta > $estoque_atual)
                    {
                        throw new Exception("Quantidade indisponível no estoque para {$nome_item}. Estoque atual: {$estoque_atual}.");
                    }

                    $item->stock = $estoque_atual - $delta;
                    $item->total_saida = $total_saida_atual + $delta;
                }
                else
                {
                    $item->stock = $estoque_atual + abs($delta);
                    $item->total_saida = max(0, $total_saida_atual - abs($delta));
                }

                $item->store();
            }

            TTransaction::close();
        }
        catch (Exception $e)
        {
            if (TTransaction::get())
            {
                TTransaction::rollback();
            }

            throw $e;
        }
    }

    public function __construct($param)
    {
        parent::__construct();
        $modo_impressao = ((string) ($param['print'] ?? '0')) === '1';
        parent::setSize($modo_impressao ? 0.86 : 0.72, $modo_impressao ? 0.94 : 0.80);
        parent::setTitle($modo_impressao ? 'Impressão do chamado' : 'Detalhes do chamado');

        try
        {
            $id = (int) ($param['id'] ?? 0);
            if ($id <= 0)
            {
                throw new Exception('Chamado inválido.');
            }

            TTransaction::open('database');
            $this->garantirCamposChamado(TTransaction::get());
            $chamado = chamados::find($id);
            if (!$chamado)
            {
                $conexao = TTransaction::get();
                $id_reserva = 0;
                if ($conexao)
                {
                    $resultado = $conexao->query('SELECT id FROM chamados ORDER BY id DESC LIMIT 1');
                    $id_reserva = (int) ($resultado ? $resultado->fetchColumn() : 0);
                }

                TTransaction::close();

                if ($id_reserva > 0 && $id_reserva !== $id)
                {
                    new TMessage('warning', 'Chamado não encontrado. Abrindo o mais recente.', new TAction([__CLASS__, 'onRecarregarJanela'], ['id' => $id_reserva]));
                    return;
                }

                new TMessage('warning', 'Chamado não encontrado. Ele pode ter sido removido.');
                return;
            }
            $dono_chamado = (string) ($chamado->nome ?? '');

            if (!$this->usuarioPodeVisualizarChamado($dono_chamado))
            {
                throw new Exception('Você não tem permissão para visualizar este chamado.');
            }
            $sigla_setor_banco = trim((string) ($chamado->sigla_setor ?? ''));
            $nome_setor_banco = trim((string) ($chamado->nome_setor ?? ''));
            $dados_setor = ['sigla' => $sigla_setor_banco, 'nome' => $nome_setor_banco];

            $dados_chamado = [
                'id'           => (string) $chamado->id,
                'nome'         => (string) ($chamado->nome ?? ''),
                'telefone'     => (string) ($chamado->telefone ?? ''),
                'nome_maquina' => (string) ($chamado->nome_maquina ?? ''),
                'titulo'       => (string) ($chamado->titulo ?? ''),
                'descricao'    => (string) ($chamado->descricao ?? ''),
                'descricao_secundaria'=> (string) ($chamado->descricao_secundaria ?? ''),
                'descricao_secundaria_historico' => (string) ($chamado->descricao_secundaria_historico ?? ''),
                'abertura'     => (string) ($chamado->data_abertura ?? ''),
                'print'        => (string) ($chamado->print ?? ''),
                'anydesk'      => (string) ($chamado->anydesk ?? ''),
                'setor_sigla'  => (string) ($dados_setor['sigla'] ?? ''),
                'setor_nome'   => (string) ($dados_setor['nome'] ?? ''),
                'nome_item'    => (string) ($chamado->nome_item ?? ''),
                'quantidade_item' => (string) ($chamado->quantidade_item ?? '1'),
            ];
            TTransaction::close();

            $passo_chamado = $this->carregarPassoChamado($id);
            $caminhos_print = $this->resolverArquivosImagem($dados_chamado['print']);

            $id_tema = 'ticket-detail-root-' . $id;
            $estrutura = new TElement('div');
            $estrutura->{'id'} = $id_tema;
            $estrutura->{'class'} = 'ticket-theme-root';
            $estrutura->add($this->montarEstilos());
            if (!$modo_impressao)
            {
                $estrutura->add($this->montarAlternadorTema($id_tema));
                $estrutura->add($this->montarBarraAcoes($id));
            }
            $estrutura->add($this->montarCabecalho($dados_chamado, $passo_chamado));
            $estrutura->add($this->montarGradeMeta($dados_chamado));
            $estrutura->add($this->montarCardDescricao($dados_chamado['descricao']));
            if (!$modo_impressao && $this->usuarioPodeEditarChamado($dados_chamado['nome']))
            {
                $estrutura->add($this->montarFormularioSuporte($dados_chamado));
            }
            $estrutura->add($this->montarCardDescricaoSecundaria($dados_chamado['descricao_secundaria'], $dados_chamado['descricao_secundaria_historico']));
            $estrutura->add($this->montarCardPrint($caminhos_print));
            $estrutura->add($this->montarScriptTema($id_tema, $modo_impressao));

            $caixa = new TVBox;
            $caixa->style = 'width: 100%; padding: 12px;';
            $caixa->add($estrutura);

            parent::add($caixa);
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

    private function montarEstilos()
    {
        $arquivo_css = 'app/resources/ticket-detail-window.css';
        $versao = file_exists($arquivo_css) ? (string) filemtime($arquivo_css) : '1';
        $link = $this->h($arquivo_css . '?v=' . $versao);

        return "<link rel='stylesheet' type='text/css' href='{$link}'><style>.ticket-form-wrap .tfile_del_icon{display:none !important;}.ticket-form-wrap .tfile_link_wrapper{display:none !important;}.ticket-form-wrap .tfile_row_2,.ticket-form-wrap .progress-bar{display:none !important;}</style>";
    }

    private function montarAlternadorTema($id_tema)
    {
        $id_seguro = $this->h($id_tema);
        return "
            <div class='ticket-theme-toggle'>
                <button id='{$id_seguro}-btn' style = 'width: 140px;' type='button' class='ticket-theme-btn'>Modo escuro</button>
            </div>";
    }

    private function montarBarraAcoes($id)
    {
        $id_seguro = (int) $id;
        return "
            <div class='ticket-actions'>
                <a class='ticket-theme-btn' style = 'background-color: #1B2433; text-align: center; font-size: 15px; color: white;' href='index.php?class=TicketPrintView&id={$id_seguro}' target='_blank' rel='noopener noreferrer'>Imprimir chamado</a>
            </div>";
    }

    private function montarScriptTema($id_tema, $modo_impressao = false)
    {
        if ($modo_impressao)
        {
            return "
            <script>
                (function() {
                    var runPrintWhenReady = function() {
                        var imgs = Array.prototype.slice.call(document.querySelectorAll('.ticket-print-img'));
                        if (imgs.length === 0) {
                            window.setTimeout(function() { window.print(); }, 350);
                            return;
                        }

                        var pendentes = 0;
                        var pronto = function() {
                            pendentes--;
                            if (pendentes <= 0) {
                                window.setTimeout(function() { window.print(); }, 350);
                            }
                        };

                        imgs.forEach(function(img) {
                            if (img.complete) { return; }
                            pendentes++;
                            img.addEventListener('load', pronto, { once: true });
                            img.addEventListener('error', pronto, { once: true });
                        });

                        if (pendentes === 0) {
                            window.setTimeout(function() { window.print(); }, 350);
                        }
                    };

                    if (document.readyState === 'complete') {
                        runPrintWhenReady();
                    } else {
                        window.addEventListener('load', runPrintWhenReady, { once: true });
                    }
                })();
            </script>";
        }

        $id_seguro = $this->h($id_tema);
        return "
            <script>
                (function() {
                    var root = document.getElementById('{$id_seguro}');
                    var btn = document.getElementById('{$id_seguro}-btn');
                    if (!root || !btn) { return; }
                    var storageKey = 'ticket_detail_theme';
                    var applyTheme = function(theme) {
                        var dark = theme === 'dark';
                        root.classList.toggle('dark', dark);
                        btn.textContent = dark ? 'Modo claro' : 'Modo escuro';
                    };
                    var saved = localStorage.getItem(storageKey);
                    applyTheme(saved === 'dark' ? 'dark' : 'light');
                    btn.addEventListener('click', function() {
                        var dark = root.classList.contains('dark');
                        var next = dark ? 'light' : 'dark';
                        localStorage.setItem(storageKey, next);
                        applyTheme(next);
                    });

                    var modal = root.querySelector('.ticket-image-modal');
                    var modalImg = modal ? modal.querySelector('.ticket-image-modal-content') : null;
                    var closeModalBtn = modal ? modal.querySelector('.ticket-image-modal-close') : null;
                    var closeModal = function() {
                        if (!modal || !modalImg) { return; }
                        modal.classList.remove('open');
                        modalImg.removeAttribute('src');
                    };
                    var openModal = function(src) {
                        if (!modal || !modalImg || !src) { return; }
                        modalImg.setAttribute('src', src);
                        modal.classList.add('open');
                    };

                    root.querySelectorAll('.ticket-open-modal').forEach(function(el) {
                        el.addEventListener('click', function(ev) {
                            ev.preventDefault();
                            openModal(el.getAttribute('data-img') || el.getAttribute('src'));
                        });
                    });

                    if (closeModalBtn) {
                        closeModalBtn.addEventListener('click', closeModal);
                    }
                    if (modal) {
                        modal.addEventListener('click', function(ev) {
                            if (ev.target === modal) { closeModal(); }
                        });
                    }
                    document.addEventListener('keydown', function(ev) {
                        if (ev.key === 'Escape' && modal && modal.classList.contains('open')) {
                            closeModal();
                        }
                    });

                    root.querySelectorAll('.js-secondary-grid').forEach(function(grid) {
                        var cards = Array.prototype.slice.call(grid.querySelectorAll('.ticket-secondary-card'));
                        var pager = grid.parentElement ? grid.parentElement.querySelector('.js-secondary-pagination') : null;
                        var prev = pager ? pager.querySelector('.js-secondary-prev') : null;
                        var next = pager ? pager.querySelector('.js-secondary-next') : null;
                        var info = pager ? pager.querySelector('.js-secondary-page-info') : null;
                        var pageSize = parseInt(grid.getAttribute('data-page-size') || '5', 10);
                        if (!pageSize || pageSize < 1) { pageSize = 5; }

                        var page = 1;
                        var totalPages = Math.max(1, Math.ceil(cards.length / pageSize));
                        var renderPage = function() {
                            var start = (page - 1) * pageSize;
                            var end = start + pageSize;
                            cards.forEach(function(card, idx) {
                                card.style.display = (idx >= start && idx < end) ? '' : 'none';
                            });
                            if (info) {
                                info.textContent = 'Pagina ' + page + ' de ' + totalPages;
                            }
                            if (prev) {
                                prev.disabled = page <= 1;
                            }
                            if (next) {
                                next.disabled = page >= totalPages;
                            }
                            if (pager) {
                                pager.style.display = cards.length > pageSize ? 'flex' : 'none';
                            }
                        };

                        if (prev) {
                            prev.addEventListener('click', function() {
                                if (page > 1) {
                                    page--;
                                    renderPage();
                                }
                            });
                        }
                        if (next) {
                            next.addEventListener('click', function() {
                                if (page < totalPages) {
                                    page++;
                                    renderPage();
                                }
                            });
                        }

                        renderPage();
                    });
                })();
            </script>";
    }

    private function montarCabecalho(array $dados_chamado, $passo_chamado)
    {
        $titulo = $this->h($dados_chamado['titulo'] ?: 'Sem titulo');
        $abertura_formatada = $this->h($this->formatarDataHora($dados_chamado['abertura']));
        $passo = $this->h($passo_chamado);
        $id = $this->h($dados_chamado['id']);

        return "
            <div class='ticket-detail ticket-header'>
                <h3 class='ticket-title'>{$titulo}</h3>
                <div class='ticket-subtitle'>Abertura em {$abertura_formatada}</div>
                <div class='ticket-badges'>
                    <span class='ticket-badge id'>Chamado #{$id}</span>
                    <span class='ticket-badge step'>Passo: {$passo}</span>
                </div>
            </div>";
    }

    private function montarGradeMeta(array $dados_chamado)
    {
        $usuario = $this->h($dados_chamado['nome'] ?: '-');
        $telefone = $this->h($dados_chamado['telefone'] ?: '-');
        $maquina = $this->h($dados_chamado['nome_maquina'] ?: '-');
        $anydesk = $this->h($dados_chamado['anydesk'] ?: '-');
        $setor_sigla = $this->h($dados_chamado['setor_sigla'] ?: '-');
        $setor_nome = $this->h($dados_chamado['setor_nome'] ?: '-');
        $resumo_itens = $this->resumirItensChamado($this->normalizarItensChamado($dados_chamado['nome_item'], $dados_chamado['quantidade_item'], true));

        return "
            <div class='ticket-grid'>
                <div class='ticket-card'>
                    <div class='label'>Usuário</div>
                    <div class='value'>{$usuario}</div>
                </div>
                <div class='ticket-card'>
                    <div class='label'>Telefone</div>
                    <div class='value'>{$telefone}</div>
                </div>
                <div class='ticket-card'>
                    <div class='label'>Máquina</div>
                    <div class='value'>{$maquina}</div>
                </div>
                <div class='ticket-card'>
                    <div class='label'>AnyDesk</div>
                    <div class='value'>{$anydesk}</div>
                </div>
                <div class='ticket-card'>
                    <div class='label'>Sigla do setor</div>
                    <div class='value'>{$setor_sigla}</div>
                </div>
                <div class='ticket-card'>
                    <div class='label'>Nome do setor</div>
                    <div class='value'>{$setor_nome}</div>
                </div>
                <div class='ticket-card'>
                    <div class='label'>Itens</div>
                    <div class='value'>{$resumo_itens}</div>
                </div>
            </div>";
    }

    private function montarCardDescricao($descricao)
    {
        $descricao_formatada = trim((string) $descricao) === '' ? '-' : $this->h($descricao);

        return "
            <div class='ticket-section'>
                <div class='head'>Descrição do chamado</div>
                <div class='body'>
                    <div class='ticket-description'>{$descricao_formatada}</div>
                </div>
            </div>";
    }

    private function montarCardDescricaoSecundaria($descricaosecun, $historico_bruto = '')
    {
        $entradas_historico = $this->processarEntradasHistoricoSecundario($historico_bruto);
        $descricoes = $this->processarDescricoesSecundarias($descricaosecun);
        $conteudo_card = "<div class='ticket-description'>-</div>";

        if (!empty($entradas_historico))
        {
            $itens = '';
            foreach ($entradas_historico as $entrada)
            {
                $texto = $this->h($entrada['texto']);
                $data_formatada = $this->h($this->formatarDataHora($entrada['criado_em']));
                $usuario_autor = $this->h($entrada['usuario'] !== '' ? $entrada['usuario'] : 'Não informado');
                $itens .= "
                    <div class='ticket-secondary-card'>
                        <div class='ticket-secondary-text'>{$texto}</div>
                        <div class='ticket-secondary-date'>Criado em {$data_formatada} por {$usuario_autor}</div>
                    </div>";
            }

            $conteudo_card = "
                <div class='ticket-secondary-grid js-secondary-grid' data-page-size='5'>{$itens}</div>
                <div class='ticket-secondary-pagination js-secondary-pagination'>
                    <button type='button' class='ticket-secondary-page-btn js-secondary-prev'>Anterior</button>
                    <span class='ticket-secondary-page-info js-secondary-page-info'></span>
                    <button type='button' class='ticket-secondary-page-btn js-secondary-next'>Próxima</button>
                </div>";
        }
        else if (!empty($descricoes))
        {
            $itens = '';
            foreach ($descricoes as $descricao_formatada)
            {
                $texto = $this->h($descricao_formatada);
                $itens .= "
                    <div class='ticket-secondary-card'>
                        <div class='ticket-secondary-text'>{$texto}</div>
                    </div>";
            }

            $conteudo_card = "
                <div class='ticket-secondary-grid js-secondary-grid' data-page-size='5'>{$itens}</div>
                <div class='ticket-secondary-pagination js-secondary-pagination'>
                    <button type='button' class='ticket-secondary-page-btn js-secondary-prev'>Anterior</button>
                    <span class='ticket-secondary-page-info js-secondary-page-info'></span>
                    <button type='button' class='ticket-secondary-page-btn js-secondary-next'>Próxima</button>
                </div>";
        }

        return "
            <div class='ticket-section'>
                <div class='head'>Descrição secundária</div>
                <div class='body'>
                    {$conteudo_card}
                </div>
            </div>";
    }
    private function montarCardPrint(array $caminhos_print)
    {
        if (empty($caminhos_print))
        {
            return "
                <div class='ticket-section'>
                    <div class='head'>Print</div>
                    <div class='body'>
                        <div class='ticket-print-empty'>Nenhuma imagem vinculada a este chamado.</div>
                    </div>
                </div>";
        }

        $itens = '';

        foreach ($caminhos_print as $indice => $caminho_print)
        {
            $imagem = $this->h($caminho_print);
            $itens .= "
                    <div class='ticket-print-item'>
                        <img class='ticket-print-img ticket-open-modal' data-img='{$imagem}' src='{$imagem}' alt='Print do chamado'>
                    </div>";
        }

        return "
            <div class='ticket-section'>
                <div class='head'>Print</div>
                <div class='body'>
                    <div class='ticket-print-gallery'>{$itens}
                    </div>
                    <div class='ticket-image-modal'>
                        <button type='button' class='ticket-image-modal-close' aria-label='Fechar'>&times;</button>
                        <img class='ticket-image-modal-content' alt='Imagem ampliada do chamado'>
                    </div>
                </div>
            </div>";
    }

    private function montarFormularioSuporte(array $dados_chamado)
    {
        $id = new THidden('id');
        $telefone = new TEntry('telefone');
        $maquina = new TEntry('nome_maquina');
        $anydesk = new TEntry('anydesk');
        $setor_sigla = new TCombo('setor_sigla');
        $setor_nome = new TEntry('setor_nome');
        $nome_item = new TCombo('nome_item[]');
        $quantidade_item = new TEntry('quantidade_item[]');
        $nova_descricao_secundaria_texto = new TText('nova_descricao_secundaria');
        $print = new TMultiFile('print');
        $itens_lista = new TFieldList;
        $lbl_telefone = new TLabel('Telefone');
        $lbl_maquina = new TLabel('Máquina');
        $lbl_anydesk = new TLabel('AnyDesk');
        $lbl_setor_sigla = new TLabel('Sigla do setor');
        $lbl_setor_nome = new TLabel('Nome do setor');
        $lbl_descricaosecundaria = new TLabel('Descrição secundária');
        $lbl_print = new TLabel('Print');
        $lbl_telefone->setProperty('class', 'ticket-form-label');
        $lbl_maquina->setProperty('class', 'ticket-form-label');
        $lbl_anydesk->setProperty('class', 'ticket-form-label');
        $lbl_setor_sigla->setProperty('class', 'ticket-form-label');
        $lbl_setor_nome->setProperty('class', 'ticket-form-label');
        $lbl_descricaosecundaria->setProperty('class', 'ticket-form-label');
        $lbl_print->setProperty('class', 'ticket-form-label');

        $telefone->setSize('100%');
        $telefone->setProperty('maxlength', '20');
        $telefone->setProperty('inputmode', 'tel');
        $telefone->disableAutoComplete();
        $telefone->placeholder = 'Ex.: (11) 99999-9999';
        $maquina->setSize('100%');
        $maquina->setProperty('required', 'required');
        $maquina->disableAutoComplete();
        $maquina->placeholder = 'Ex.: PC-001';
        $anydesk->setSize('100%');
        $anydesk->setProperty('maxlength', '10');
        $anydesk->setProperty('inputmode', 'numeric');
        $anydesk->setProperty('pattern', '[0-9]{9}');
        $anydesk->setProperty('required', 'required');
        $anydesk->placeholder = 'Ex.: 123456789';
        $setor_sigla->setSize('100%');
        $setor_sigla->setProperty('required', 'required');
        $setor_sigla->addItems($this->obterSetoresSiglas());
        $setor_sigla->enableSearch();
        $setor_nome->setSize('100%');
        $setor_nome->setProperty('maxlength', '120');
        $setor_nome->disableAutoComplete();
        $setor_nome->placeholder = 'Ex.: Tecnologia da Informação';
        $nome_item->setSize('100%');
        $nome_item->addItems(array_combine(self::ITENS_PREDEFINIDOS, self::ITENS_PREDEFINIDOS));
        $nome_item->enableSearch();
        $quantidade_item->setSize('100%');
        $quantidade_item->setValue(1);
        $quantidade_item->setProperty('type', 'number');
        $quantidade_item->setProperty('min', '1');
        $quantidade_item->disableAutoComplete();
        $nova_descricao_secundaria_texto->setSize('100%', 90);
        $nova_descricao_secundaria_texto->placeholder = 'Digite uma nova Descrição';
        $print->setSize('100%');
        $print->enableFileHandling();
        $print->setAllowedExtensions(['png', 'jpg', 'jpeg']);
        $itens_lista->generateAria();
        $itens_lista->width = '100%';
        $itens_lista->name = 'ticket_items_list';
        $itens_lista->addField('Item', $nome_item, ['width' => '70%']);
        $itens_lista->addField('Quantidade', $quantidade_item, ['width' => '30%']);
        $itens_lista->addHeader();
        $itens_lista->addDetail(new stdClass);
        $itens_lista->disablePostEmptyRow();
        $itens_lista->addCloneAction();
        $this->itens_lista = $itens_lista;

        $this->form = new BootstrapFormBuilder('form_ticket_detail_support');
        $this->form->setFormTitle('Preencher dados de atendimento');
        $this->form->setProperty('class', 'ticket-form-wrap');
        $this->form->setProperty('style', 'margin-bottom: 12px;');
        $this->form->addFields([$id]);
        $this->form->addFields([$lbl_telefone], [$telefone]);
        $this->form->addFields([$lbl_maquina], [$maquina]);
        $this->form->addFields([$lbl_anydesk], [$anydesk]);
        $this->form->addFields([$lbl_setor_sigla], [$setor_sigla]);
        $this->form->addFields([$lbl_setor_nome], [$setor_nome]);
        $this->form->addField($nome_item);
        $this->form->addField($quantidade_item);
        $this->form->addFields([new TLabel('Itens e quantidades')], [$itens_lista]);
        $this->form->addFields([$lbl_descricaosecundaria], [$nova_descricao_secundaria_texto]);
        $this->form->addFields([$lbl_print], [$print]);
        $setor_sigla->setChangeAction(new TAction([__CLASS__, 'onChangeSetor']));
        $maquina->addValidation('Máquina', new TRequiredValidator);
        $anydesk->addValidation('AnyDesk', new TRequiredValidator);
        $setor_sigla->addValidation('Sigla do setor', new TRequiredValidator);
        $print->addValidation('Print', new TRequiredValidator);
        $this->form->addAction('Salvar dados', new TAction([$this, 'onSalvarDadosSuporte']), 'fa:save');

        $anydesk->disableAutoComplete();

        $itens_chamado = $this->normalizarItensChamado($dados_chamado['nome_item'], $dados_chamado['quantidade_item'], true);
        if (empty($itens_chamado))
        {
            $itens_chamado[] = ['nome_item' => '', 'quantidade_item' => 1];
        }
        if (count($itens_chamado) > 1)
        {
            TFieldList::addRows('ticket_items_list', count($itens_chamado) - 1, 10);
        }

        $data = new stdClass;
        $data->id = $dados_chamado['id'];
        $data->telefone = $dados_chamado['telefone'];
        $data->nome_maquina = $dados_chamado['nome_maquina'];
        $data->anydesk = $dados_chamado['anydesk'];
        $data->setor_sigla = $dados_chamado['setor_sigla'];
        $data->setor_nome = $dados_chamado['setor_nome'];
        $data->nova_descricao_secundaria = '';
        $data->print = $this->extrairNomesImagensSalvas($dados_chamado['print']);
        $this->form->setData($data);

        $dados_itens = new stdClass;
        $dados_itens->nome_item = array_column($itens_chamado, 'nome_item');
        $dados_itens->quantidade_item = array_column($itens_chamado, 'quantidade_item');
        TForm::sendData('form_ticket_detail_support', $dados_itens, false, true, count($itens_chamado) > 1 ? 400 : 50);

        return $this->form;
    }

    public function onSalvarDadosSuporte($param)
    {
        $id = (int) ($param['id'] ?? 0);

        try
        {
            if ($id <= 0)
            {
                throw new Exception('Chamado inválido.');
            }

            TTransaction::open('database');
            $this->garantirCamposChamado(TTransaction::get());
            $chamado = chamados::find($id);
            if (!$chamado)
            {
                throw new Exception('Chamado não encontrado. Ele pode ter sido removido.');
            }

            if (!$this->usuarioPodeEditarChamado((string) ($chamado->nome ?? '')))
            {
                throw new Exception('Você não tem permissão para editar este chamado.');
            }

            $itens_anteriores = $this->normalizarItensChamado($chamado->nome_item ?? '', $chamado->quantidade_item ?? '', true);

            $anydesk_informado = trim((string) ($param['anydesk'] ?? ''));
            if ($anydesk_informado === '')
            {
                throw new Exception('O AnyDesk é obrigatório.');
            }
            $digitos_anydesk = preg_replace('/\D/', '', $anydesk_informado);
            if (!preg_match('/^\d{10}$/', $digitos_anydesk))
            {
                throw new Exception('AnyDesk deve conter de 9 á 10 numeros.');
            }
            $maquina_informada = trim((string) ($param['nome_maquina'] ?? ''));
            if ($maquina_informada === '')
            {
                throw new Exception('Maquina é obrigatória.');
            }
            $setor_sigla = strtoupper(trim((string) ($param['setor_sigla'] ?? '')));
            if ($setor_sigla === '')
            {
                throw new Exception('A sigla do setor é obrigatória.');
            }
            $setores_disponiveis = $this->obterSetoresSiglas();
            if (!isset($setores_disponiveis[$setor_sigla]))
            {
                throw new Exception('Sigla de setor inválida.');
            }
            $setor_nome = trim((string) ($param['setor_nome'] ?? ''));
            if (mb_strlen($setor_nome) > 120)
            {
                $setor_nome = mb_substr($setor_nome, 0, 120);
            }
            $itens_novos = $this->normalizarItensPostados($this->itens_lista ? $this->itens_lista->getPostData() : []);
            $this->sincronizarEstoqueChamado($itens_anteriores, $itens_novos);
            $telefone_informado = trim((string) ($param['telefone'] ?? ''));
            if (mb_strlen($telefone_informado) > 20)
            {
                $telefone_informado = mb_substr($telefone_informado, 0, 20);
            }
            $novos_textos_secundarios = $this->normalizarEntradaDescricoesSecundarias($param['nova_descricao_secundaria'] ?? '');
            $chamado->telefone = $telefone_informado;
            $chamado->nome_maquina = $maquina_informada;
            $chamado->anydesk = $digitos_anydesk;
            $chamado->sigla_setor = $setor_sigla;
            $chamado->nome_setor = $setor_nome;
            $chamado->nome_item = empty($itens_novos) ? '' : json_encode(array_column($itens_novos, 'nome_item'), JSON_UNESCAPED_UNICODE);
            $chamado->quantidade_item = empty($itens_novos) ? '' : json_encode(array_map('intval', array_column($itens_novos, 'quantidade_item')));
            $descricoes_secundarias = $this->processarDescricoesSecundarias($chamado->descricao_secundaria ?? '');
            $historico_secundario = $this->processarEntradasHistoricoSecundario($chamado->descricao_secundaria_historico ?? '');
            $criado_em = date('Y-m-d H:i:s');
            $autor = trim((string) TSession::getValue('username'));
            if ($autor === '')
            {
                $autor = trim((string) TSession::getValue('login'));
            }
            foreach ($novos_textos_secundarios as $texto)
            {
                $descricoes_secundarias[] = $texto;
                $historico_secundario[] = [
                    'texto' => $texto,
                    'criado_em' => $criado_em,
                    'usuario' => $autor,
                ];
            }
            $chamado->descricao_secundaria = empty($descricoes_secundarias) ? '' : json_encode(array_values(array_unique($descricoes_secundarias)), JSON_UNESCAPED_UNICODE);
            $chamado->descricao_secundaria_historico = empty($historico_secundario) ? '' : json_encode($historico_secundario, JSON_UNESCAPED_UNICODE);

            $imagens_existentes = $this->extrairNomesImagensSalvas($chamado->print ?? '');
            $imagens_enviadas = $this->extrairNomesArquivosEnviados($param['print'] ?? []);
            $nomes_destino = [];

            foreach ($imagens_enviadas as $imagem_enviada)
            {
                if (in_array($imagem_enviada, $imagens_existentes))
                {
                    $nomes_destino[] = $imagem_enviada;
                    continue;
                }

                if (file_exists(self::UPLOAD_DIR . '/' . $imagem_enviada))
                {
                    $nomes_destino[] = $imagem_enviada;
                    continue;
                }

                if (!file_exists('tmp/' . $imagem_enviada))
                {
                    throw new Exception('Arquivo de imagem temporario não encontrado: tmp/' . $imagem_enviada);
                }

                $nomes_destino[] = $this->armazenarImagemEnviada($imagem_enviada, $chamado->id);
            }

            $chamado->print = empty($nomes_destino) ? '' : json_encode(array_values(array_unique($nomes_destino)));

            $chamado->store();
            TTransaction::close();

            new TMessage('info', 'Dados atualizados com sucesso.', new TAction([__CLASS__, 'onRecarregarJanela'], ['id' => $id]));
        }
        catch (Exception $e)
        {
            if (TTransaction::get())
            {
                TTransaction::rollback();
            }
            $acao = $id > 0 ? new TAction([__CLASS__, 'onRecarregarJanela'], ['id' => $id]) : null;
            new TMessage('error', $e->getMessage(), $acao);
        }
    }

    public static function onRecarregarJanela($param)
    {
        AdiantiCoreApplication::loadPage(__CLASS__, '', ['id' => $param['id'] ?? 0, 'register_state' => 'false']);
    }

    private function usuarioPodeVisualizarChamado($dono_chamado)
    {
        $ids_grupo = (array) TSession::getValue('usergroupids');
        $usuario_login = (string) TSession::getValue('login');
        $usuario = (string) TSession::getValue('username');

        if (in_array(1, $ids_grupo) || $usuario_login === 'admin')
        {
            return true;
        }

        return $usuario === (string) $dono_chamado;
    }

    private function usuarioPodeEditarChamado($dono_chamado)
    {
        $ids_grupo = (array) TSession::getValue('usergroupids');
        $usuario_login = (string) TSession::getValue('login');
        $usuario = (string) TSession::getValue('username');

        if (in_array(1, $ids_grupo) || $usuario_login === 'admin')
        {
            return true;
        }

        return $usuario === (string) $dono_chamado;
    }

    private function carregarPassoChamado($chamado_id)
    {
        $passo_padrao = 'Abertura';

        try
        {
            TTransaction::open('permission');
            $preferencia = SystemPreference::find('ticket_followup_ticket_steps');
            $mapa_passos = [];
            if ($preferencia && !empty($preferencia->value))
            {
                $decodificado = json_decode($preferencia->value, true);
                if (is_array($decodificado))
                {
                    $mapa_passos = $decodificado;
                }
            }
            TTransaction::close();

            return (string) ($mapa_passos[$chamado_id] ?? $passo_padrao);
        }
        catch (Exception $e)
        {
            if (TTransaction::get())
            {
                TTransaction::rollback();
            }
            return $passo_padrao;
        }
    }

    private function resolverArquivosImagem($valor)
    {
        $caminhos = [];

        foreach ($this->extrairNomesImagensSalvas($valor) as $arquivo)
        {
            $caminho = $this->resolverCaminhoImagem($arquivo);
            if ($caminho)
            {
                $caminhos[] = $caminho;
            }
        }

        return array_values(array_unique($caminhos));
    }

    private function extrairNomesImagensSalvas($valor_bruto)
    {
        if (empty($valor_bruto))
        {
            return [];
        }

        $valor = is_array($valor_bruto) ? $valor_bruto : [(string) $valor_bruto];
        $arquivos = [];

        foreach ($valor as $item)
        {
            if (is_array($item))
            {
                foreach ($item as $subitem)
                {
                    $arquivo = $this->extrairNomeArquivoDoValor($subitem);
                    if ($arquivo)
                    {
                        $arquivos[] = $arquivo;
                    }
                }
                continue;
            }

            $texto_bruto = trim((string) $item);
            if ($texto_bruto === '')
            {
                continue;
            }

            $decodificado = json_decode(urldecode($texto_bruto), true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decodificado) && array_keys($decodificado) === range(0, count($decodificado) - 1))
            {
                foreach ($decodificado as $entrada)
                {
                    $arquivo = $this->extrairNomeArquivoDoValor($entrada);
                    if ($arquivo)
                    {
                        $arquivos[] = $arquivo;
                    }
                }
                continue;
            }

            $arquivo = $this->extrairNomeArquivoDoValor($texto_bruto);
            if ($arquivo)
            {
                $arquivos[] = $arquivo;
            }
        }

        return array_values(array_unique($arquivos));
    }

    private function processarDescricoesSecundarias($valor_bruto)
    {
        if ($valor_bruto === null)
        {
            return [];
        }

        $origem = $valor_bruto;
        if (!is_array($origem))
        {
            $texto_bruto = trim((string) $origem);
            if ($texto_bruto === '')
            {
                return [];
            }

            $decodificado = json_decode($texto_bruto, true);
            if (json_last_error() === JSON_ERROR_NONE)
            {
                $origem = $decodificado;
            }
            else
            {
                $origem = $this->normalizarEntradaDescricoesSecundarias($texto_bruto);
            }
        }

        if (!is_array($origem))
        {
            return [];
        }

        $e_associativo = array_keys($origem) !== range(0, count($origem) - 1);
        if ($e_associativo && (isset($origem['texto']) || isset($origem['descricao'])))
        {
            $origem = [$origem];
        }

        $descricoes = [];

        foreach ($origem as $item)
        {
            if (is_array($item))
            {
                $texto = trim((string) ($item['texto'] ?? ($item['descricao'] ?? '')));
            }
            else
            {
                $texto = trim((string) $item);
            }

            if ($texto === '')
            {
                continue;
            }

            $descricoes[] = $texto;
        }

        return array_values(array_unique($descricoes));
    }

    private function processarEntradasHistoricoSecundario($valor_bruto)
    {
        if ($valor_bruto === null)
        {
            return [];
        }

        $origem = $valor_bruto;
        if (!is_array($origem))
        {
            $texto_bruto = trim((string) $origem);
            if ($texto_bruto === '')
            {
                return [];
            }

            $decodificado = json_decode($texto_bruto, true);
            if (json_last_error() === JSON_ERROR_NONE)
            {
                $origem = $decodificado;
            }
            else
            {
                return [];
            }
        }

        if (!is_array($origem))
        {
            return [];
        }

        $e_associativo = array_keys($origem) !== range(0, count($origem) - 1);
        if ($e_associativo && (isset($origem['texto']) || isset($origem['descricao'])))
        {
            $origem = [$origem];
        }

        $entradas = [];
        foreach ($origem as $item)
        {
            if (!is_array($item))
            {
                continue;
            }

            $texto = trim((string) ($item['texto'] ?? ($item['descricao'] ?? '')));
            if ($texto === '')
            {
                continue;
            }

            $entradas[] = [
                'texto' => $texto,
                'criado_em' => trim((string) ($item['criado_em'] ?? ($item['data'] ?? ($item['created_at'] ?? '')))),
                'usuario' => trim((string) ($item['usuario'] ?? ($item['autor'] ?? ($item['username'] ?? '')))),
            ];
        }

        return $entradas;
    }

    private function normalizarEntradaDescricoesSecundarias($valor_bruto)
    {
        $valores = is_array($valor_bruto) ? $valor_bruto : preg_split("/\r\n|\n|\r/", (string) $valor_bruto);
        $normalizados = [];

        foreach ($valores as $valor)
        {
            $texto = trim((string) $valor);
            if ($texto !== '')
            {
                $normalizados[] = $texto;
            }
        }

        return array_values(array_unique($normalizados));
    }

    private function extrairNomesArquivosEnviados($valor_bruto)
    {
        if (empty($valor_bruto))
        {
            return [];
        }

        $itens = is_array($valor_bruto) ? $valor_bruto : [$valor_bruto];
        $arquivos = [];

        foreach ($itens as $item)
        {
            $arquivo = $this->extrairNomeArquivoDoValor($item);
            if ($arquivo)
            {
                $arquivos[] = $arquivo;
            }
        }

        return array_values(array_unique($arquivos));
    }

    private function extrairNomeArquivoDoValor($valor)
    {
        if (is_array($valor))
        {
            if (!empty($valor['fileName']))
            {
                return basename((string) $valor['fileName']);
            }

            return null;
        }

        $texto_bruto = trim((string) $valor);
        if ($texto_bruto === '')
        {
            return null;
        }

        $decodificado = json_decode(urldecode($texto_bruto), true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decodificado))
        {
            if (!empty($decodificado['fileName']))
            {
                return basename((string) $decodificado['fileName']);
            }

            return null;
        }

        return basename($texto_bruto);
    }

    private function resolverCaminhoImagem($arquivo)
    {
        $arquivo = basename((string) $arquivo);
        if ($arquivo === '')
        {
            return null;
        }

        $candidatos = [
            "app/images/chamados/{$arquivo}",
            "app/files/{$arquivo}",
            "tmp/{$arquivo}",
        ];

        foreach ($candidatos as $caminho)
        {
            if (file_exists($caminho))
            {
                return $caminho;
            }
        }

        return null;
    }

    private function armazenarImagemEnviada($arquivo_enviado, $chamado_id)
    {
        $arquivo_origem = 'tmp/' . $arquivo_enviado;
        if (!file_exists($arquivo_origem))
        {
            throw new Exception('Arquivo de imagem temporario não encontrado: ' . $arquivo_origem);
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $tipo_mime = $finfo->file($arquivo_origem);
        if (!in_array($tipo_mime, ['image/png', 'image/jpeg']))
        {
            throw new Exception('Apenas arquivos PNG e JPEG são permitidos. ');
        }

        $extensao = strtolower(pathinfo($arquivo_enviado, PATHINFO_EXTENSION));
        $extensao = in_array($extensao, ['png', 'jpg', 'jpeg']) ? $extensao : 'jpg';
        $nome_destino = 'chamado_' . $chamado_id . '_' . uniqid('', true) . '.' . $extensao;
        $arquivo_destino = self::UPLOAD_DIR . '/' . $nome_destino;

        if (!rename($arquivo_origem, $arquivo_destino))
        {
            throw new Exception('Falha ao mover imagem para a pasta final.');
        }

        return $nome_destino;
    }

    private function obterSetoresSiglas()
    {
        return [
            'SECMAN' => 'SECMAN',
            'SECDES' => 'SECDES',
            'SECEDU' => 'SECEDU',
            'SECJUR' => 'SECJUR',
            'SECTRAN' => 'SECTRAN',
            'SECINT' => 'SECINT',
            'SECTUR' => 'SECTUR',
            'SECURB' => 'SECURB',
            'SETDAS' => 'SETDAS',
            'SECSAU' => 'SECSAU',
            'SECADM' => 'SECADM',
            'SECPLA' => 'SECPLA',
            'SECOBR' => 'SECOBR',
            'SECAGR' => 'SECAGR',
            'SECGAB' => 'SECGAB',
            'SECFAZ' => 'SECFAZ',
            'SECESP' => 'SECESP',
            'GABINETE DO PREFEITO' => 'GABINETE DO PREFEITO',
            'CONTROLADORIA GERAL INTERNA' => 'CONTROLADORIA GERAL INTERNA',
        ];
    }

    private static function pegarNomeSetor($sigla)
    {
        switch ($sigla) {
            case 'SECMAN':
                return 'Secretaria de Meio Ambiente';
            
            case 'SECDES':
                return 'Secretaria de Defesa Social';
            
            case 'SECEDU':
                return 'Secretaria de Educação';

            case 'SECJUR':
                return 'Secretaria Jurídica';

            case 'SECTRAN':
                return 'Secretaria de Transportes';

            case 'SECINT':
                return 'Secretaria de Interior';

            case 'SECTUR':
                return 'Secretaria de Cultura e Turismo';

            case 'SECURB':
                return 'Secretaria de Seriviços Urbanos';

            case 'SETDAS':
                return 'Secretaria de Trabalho, Desenvolvimento e Assistência Social';

            case 'SECSAU':
                return 'Secretaria de Saúde';

            case 'SECADM':
                return 'Secretaria de Administração';
            
            case 'SECPLA':
                return 'Secretaria de Planejamento e Projetos';

            case 'SECOBR':
                return 'Secretaria de Obras e Infraestrutura';

            case 'SECAGR':
                return 'Secretaria de Agropecuária';

            case 'SECGAB':
                return 'Secretaria de Gabinete';

            case 'SECFAZ':
                return 'Secretaria de Fazenda';

            case 'SECESP':
                return 'Secretaria de Esportes e Lazer';

            case 'GABINETE DO PREFEITO':
                return 'Gabinete do Prefeito';

            case 'CONTROLADORIA GERAL INTERNA':
                return 'Controladoria Geral Interna';

            default:
                return '';
        }
    }

    private function separarSetor($valor)
    {
        $texto = trim((string) $valor);
        if ($texto === '')
        {
            return ['sigla' => '', 'nome' => ''];
        }

        $partes = preg_split('/\s*-\s*/', $texto, 2);
        $sigla = strtoupper(trim((string) ($partes[0] ?? '')));
        $nome = trim((string) ($partes[1] ?? ''));

        return ['sigla' => $sigla, 'nome' => $nome];
    }

    private function formatarDataHora($valor)
    {
        $valor = trim((string) $valor);
        if ($valor === '')
        {
            return '-';
        }

        try
        {
            $data_formatada = new DateTime($valor);
            return $data_formatada->format('d/m/Y H:i');
        }
        catch (Exception $e)
        {
            return $valor;
        }
    }

    public static function onChangeSetor($param)
    {
        $nome = self::pegarNomeSetor($param['setor_sigla']);

        TForm::sendData('form_ticket_detail_support', (object)[
            'setor_nome' => $nome
        ]);
    }

    private function h($valor)
    {
        return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
    }
}
?>





