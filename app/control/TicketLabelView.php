<?php

use Adianti\Control\TPage;
use Adianti\Database\TCriteria;
use Adianti\Database\TFilter;
use Adianti\Database\TRepository;
use Adianti\Database\TTransaction;
use Adianti\Registry\TSession;
use Adianti\Widget\Base\TElement;
use Adianti\Widget\Container\TVBox;
use Adianti\Widget\Datagrid\TDataGrid;
use Adianti\Widget\Datagrid\TDataGridColumn;
use Adianti\Widget\Dialog\TMessage;
use Adianti\Widget\Util\TXMLBreadCrumb;

class TicketLabelView extends TPage
{
    private $datagrid;

    public function __construct($param = null)
    {
        parent::__construct();

        $id = (int) ($param['id'] ?? 0);
        if ($id > 0)
        {
            $this->montarPaginaImpressao($id);
            return;
        }

        $this->montarListaChamados();
    }

    private function montarListaChamados()
    {
        $box = new TVBox;
        $box->style = 'width: 100%';
        $box->add(new TXMLBreadCrumb('menu.xml', __CLASS__));

        $this->datagrid = new TDataGrid;
        $this->datagrid->style = 'width:100%; margin-top:10px;';

        $col_cabeca = new TDataGridColumn('id', 'ID', 'center', '10%');
        $col_titulo = new TDataGridColumn('titulo', 'Título', 'center', '45%');
        $col_usuario = new TDataGridColumn('nome', 'Usuário', 'center', '25%');
        $col_etiqueta = new TDataGridColumn('etiqueta', 'Etiqueta', 'center', '20%');

        $col_etiqueta->setTransformer(function ($valor, $objeto) {
            $id = (int) ($objeto->id ?? 0);
            if ($id <= 0)
            {
                return '-';
            }

            $url = "index.php?class=TicketLabelView&id={$id}";
            return "<a class='btn btn-sm btn-primary' style = 'background-color: #1A1D20; color: white; border: 1px solid black;' href='{$url}' target='_blank' rel='noopener noreferrer'>Imprimir</a>";
        });

        $this->datagrid->addColumn($col_cabeca);
        $this->datagrid->addColumn($col_titulo);
        $this->datagrid->addColumn($col_usuario);
        $this->datagrid->addColumn($col_etiqueta);
        $this->datagrid->createModel();

        $box->add($this->datagrid);
        parent::add($box);

        $this->carregarChamados();
    }

    private function montarPaginaImpressao($id)
    {
        try
        {
            TTransaction::open('database');
            $chamado = chamados::find((int) $id);
            if (!$chamado)
            {
                throw new Exception('Chamado não encontrado.');
            }

            $dono = (string) ($chamado->nome ?? '');
            if (!$this->usuarioPodeVisualizarChamado($dono))
            {
                throw new Exception('Você não tem permissão para visualizar este chamado.');
            }

            $dados = [
                'id'           => (string) $chamado->id,
                'titulo'       => (string) ($chamado->titulo ?? ''),
                'nome'         => (string) ($chamado->nome ?? ''),
                'telefone'     => (string) ($chamado->telefone ?? ''),
                'nome_maquina' => (string) ($chamado->nome_maquina ?? ''),
                'anydesk'      => (string) ($chamado->anydesk ?? ''),
                'setor_nome'   => (string) ($chamado->nome_setor ?? ''),
                'setor_sigla'  => (string) ($chamado->sigla_setor ?? ''),
                'descricao'    => (string) ($chamado->descricao ?? ''),
                'abertura'     => (string) ($chamado->data_abertura ?? ''),
            ];
            TTransaction::close();

            $passo = $this->carregarPassoChamado((int) $dados['id']);
            $wrap = new TElement('div');
            $wrap->{'class'} = 'ticket-label-print-page';
            $wrap->add($this->montarEstilos());
            $wrap->add($this->montarScriptImpressao());
            $wrap->add($this->montarEtiqueta($dados, $passo));

            $box = new TVBox;
            $box->style = 'width:100%;';
            $box->add($wrap);
            parent::add($box);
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

    private function montarEtiqueta(array $dados, $passo)
    {
        $id = $this->h($dados['id']);
        $titulo = $this->h($dados['titulo'] ?: 'Sem título');
        $usuario = $this->h($dados['nome'] ?: '-');
        $telefone = $this->h($dados['telefone'] ?: '-');
        $maquina = $this->h($dados['nome_maquina'] ?: '-');
        $abertura = date('Y-m-d H:i:s');
        $codigo_aleatorio = strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
        $setor_nome = $this->h($dados['setor_nome'] ?: '-');
        $setor_sigla = $this->h($dados['setor_sigla'] ?: '-');
        $descricao = $this->h($dados['descricao'] ?: '-');
        $anydesk = $this->h($dados['anydesk'] ?: '-');
        $passo = $this->h((string) $passo);

        $brasao = 'app/images/BRASÃO SEM FUNDO3.png';
        $base64 = '';

        if (file_exists($brasao)) {
            $tipo = pathinfo($brasao, PATHINFO_EXTENSION);
            $data = file_get_contents($brasao);
            $base64 = 'data:image/' . $tipo . ';base64,' . base64_encode($data);
        }

        return "
            <section class='ticket-label-sheet'>
                <div class='ticket-row top'>
                    <div class='ticket-logo'><img src='{$base64}' alt='Brasão'></div>
                    <div class='ticket-prefeitura'>Prefeitura de Santa Maria de Jetibá - ES</div>
                    <div class='ticket-numero'>2026 - {$codigo_aleatorio}</div>
                </div>
                <div class='ticket-info'>
                    <div class='ticket-data'>{$abertura}</div>
                    <div class='ticket-setor'>{$setor_nome}</div>
                    <div class='ticket-setor-sigla'>{$setor_sigla}</div>
                </div>
                <div class='ticket-desc'>{$descricao}</div>
                <div id='ticket-con'>
                    <div class='ticket-tel'><strong>{$telefone}</strong></div>
                    <div class='ticket-user'>{$usuario}</div>
                </div>
            </section>";
    }

    private function montarEstilos()
    {
        return "
        <style>
            #sidebar, .navbar, .footer, #adianti_tab_area, #adianti_right_panel, #adianti_online_content,
            #debug-panel, #debug-panel *, .offcanvas-backdrop { display:none !important; }
            .wrapper, .main, #adianti_div_content_wrapper, .content, .container-fluid, #adianti_div_content {
                width:100% !important; max-width:none !important; margin:0 !important; padding:0 !important; overflow:visible !important;
            }

            html, body, .ticket-label-print-page {
                width:100%;
                min-height:100%;
                margin:0;
                padding:0;
                background:#fff;
                font-family: Arial, sans-serif;
                color:#000;
            }

            .ticket-label-sheet {
                box-sizing:border-box;
                width:100mm;
                height:30mm;
                margin:0 auto;
                padding:1.4mm 1.8mm;
                display:flex;
                flex-direction:column;
                gap:0.6mm;
                overflow:hidden;
            }

            .ticket-row.top { display:flex; align-items:center; }
            .ticket-info { display:flex; justify-content:space-between; align-items:center; padding: 2px 0px;}
            #ticket-con { display:flex; justify-content:space-between; align-items:center; padding: 1.5px 0px;}
            .ticket-prefeitura { font-size:2.3mm; line-height:1; margin-right: 90px; margin-left: 10px; }
            .ticket-logo { display:flex; align-items:center; margin-right:1mm; flex:0 0 auto; }
            .ticket-logo img { display:block; width:6mm; max-height:6mm; height:auto; object-fit:contain; }
            .ticket-numero { font-size:2.5mm; padding:0.2mm 1.2mm; line-height:1.1; }
            .ticket-data { font-size: .6em; line-height:1;}
            .ticket-setor { font-size: .6em; line-height:1;}
            .ticket-setor-sigla { font-size: .6em; line-height:1;}
            .ticket-title { font-size:2.7mm; font-weight:700; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
            .ticket-tel { font-size: .6em; line-height:1; }
            .ticket-user {font-size: .7em; line-height:1; }
            .ticket-desc { font-size: 2.5mm; overflow:hidden; text-overflow:ellipsis;  line-height:1.1; padding-bottom: 15px}

            @media print {
                @page { size:100mm 30mm; margin:0; }
                html, body { width:100mm; height:30mm; margin:0 !important; padding:0 !important; background:#fff !important; }
                .ticket-label-sheet {
                    margin:0;
                    border-radius:0;
                    break-inside:avoid-page;
                    page-break-inside:avoid;
                }
            }
        </style>";
    }

    private function montarScriptImpressao()
    {
        return "
        <script>
            (function() {
                var printNow = function() {
                    window.setTimeout(function() { window.print(); }, 250);
                };
                if (document.readyState === 'complete') {
                    printNow();
                } else {
                    window.addEventListener('load', printNow, { once: true });
                }
            })();
        </script>";
    }

    private function carregarChamados()
    {
        try
        {
            $this->datagrid->clear();
            TTransaction::open('database');

            $criterio = new TCriteria;
            if (!$this->usuarioEhAdmin())
            {
                $criterio->add(new TFilter('nome', '=', TSession::getValue('username')));
            }
            $criterio->setProperty('order', 'id DESC');

            $repositorio = new TRepository('chamados');
            $chamados = $repositorio->load($criterio);

            if ($chamados)
            {
                foreach ($chamados as $chamado)
                {
                    $this->datagrid->addItem($chamado);
                }
            }

            TTransaction::close();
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

    private function usuarioEhAdmin()
    {
        $ids_grupo = (array) TSession::getValue('usergroupids');
        $usuario_login = (string) TSession::getValue('login');
        return in_array(1, $ids_grupo) || $usuario_login === 'admin';
    }

    private function usuarioPodeVisualizarChamado($dono_chamado)
    {
        if ($this->usuarioEhAdmin())
        {
            return true;
        }

        $usuario = (string) TSession::getValue('username');
        return $usuario === (string) $dono_chamado;
    }

    private function carregarPassoChamado($chamado_id)
    {
        $passo_padrao = 'Abertura';

        try
        {
            TTransaction::open('permission');
            $preferencia = SystemPreference::find('ticket_followup_ticket_steps');
            $mapa = [];
            if ($preferencia && !empty($preferencia->value))
            {
                $decodificado = json_decode($preferencia->value, true);
                if (is_array($decodificado))
                {
                    $mapa = $decodificado;
                }
            }
            TTransaction::close();

            return (string) ($mapa[$chamado_id] ?? $passo_padrao);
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

    private function h($valor)
    {
        return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
    }
}
?>    
