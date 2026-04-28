<?php

use Adianti\Control\TPage;
use Adianti\Database\TTransaction;
use Adianti\Registry\TSession;
use Adianti\Widget\Base\TElement;
use Adianti\Widget\Container\TVBox;
use Adianti\Widget\Dialog\TMessage;

class TicketPrintView extends TPage
{
    public function __construct($param = null)
    {
        parent::__construct();

        try
        {
            $id = (int) ($param['id'] ?? 0);
            if ($id <= 0)
            {
                throw new Exception('Chamado inválido.');
            }

            TTransaction::open('database');
            $chamado = chamados::find($id);
            if (!$chamado)
            {
                throw new Exception('Chamado não encontrado.');
            }

            $dono_chamado = (string) ($chamado->nome ?? '');
            if (!$this->usuarioPodeVisualizarChamado($dono_chamado))
            {
                throw new Exception('Você não tem permissão para visualizar este chamado.');
            }

            $dados_chamado = [
                'nome' => (string) ($chamado->nome ?? ''),
                'nome_maquina' => (string) ($chamado->nome_maquina ?? ''),
                'titulo' => (string) ($chamado->titulo ?? ''),
                'descricao' => (string) ($chamado->descricao ?? ''),
                'descricao_secundaria' => (string) ($chamado->descricao_secundaria ?? ''),
                'descricao_secundaria_historico' => (string) ($chamado->descricao_secundaria_historico ?? ''),
                'abertura' => (string) ($chamado->data_abertura ?? ''),
                'print' => (string) ($chamado->print ?? ''),
                'sigla_setor' => (string) ($chamado->sigla_setor ?? ''),
                'nome_setor' => (string) ($chamado->nome_setor ?? ''),
            ];
            TTransaction::close();

            $passo_chamado = $this->carregarPassoChamado($id);
            $caminhos_print = $this->resolverArquivosImagem($dados_chamado['print']);

            $wrap = new TElement('div');
            $wrap->{'class'} = 'ticket-print-page';
            $wrap->add($this->montarEstilos());
            $wrap->add($this->montarScriptImpressao());
            $wrap->add($this->montarCabecalho($dados_chamado, $passo_chamado));
            $wrap->add($this->montarGradeMeta($dados_chamado));
            $wrap->add($this->montarCardDescricao($dados_chamado['descricao']));
            $wrap->add($this->montarCardDescricaoSecundaria($dados_chamado['descricao_secundaria'], $dados_chamado['descricao_secundaria_historico']));
            $wrap->add($this->montarCardPrint($caminhos_print));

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

    private function montarEstilos()
    {
        return "
        <style>
            #sidebar, .navbar, .footer, #adianti_tab_area, #adianti_right_panel, #adianti_online_content,
            #debug-panel, #debug-panel *, .offcanvas-backdrop { display:none !important; }
            .wrapper, .main, #adianti_div_content_wrapper, .content, .container-fluid, #adianti_div_content {
                width:100% !important; max-width:none !important; margin:0 !important; padding:0 !important; overflow:visible !important;
            }

            .ticket-print-page { font-family: Arial, sans-serif; color:#111; padding:10mm; background:#fff; }
            .ticket-header { border:1px solid #d9dfe9; border-radius:8px; padding:12px; margin-bottom:10px; }
            .ticket-title { margin:0; font-size:20px; line-height:1.3; }
            .ticket-subtitle { margin-top:4px; color:#4b5563; font-size:12px; }
            .ticket-badges { margin-top:8px; display:flex; gap:8px; flex-wrap:wrap; }
            .ticket-badge { border:1px solid #d9dfe9; border-radius:999px; padding:3px 9px; font-size:12px; font-weight:700; background:#f8fafc; }

            .ticket-grid { display:grid; grid-template-columns:1fr 1fr; gap:8px; margin-bottom:10px; }
            .ticket-card { border:1px solid #d9dfe9; border-radius:8px; overflow:hidden; }
            .ticket-card .label { background:#f8fafc; border-bottom:1px solid #d9dfe9; color:#475569; font-size:12px; padding:7px 9px; }
            .ticket-card .value { padding:9px; font-size:14px; font-weight:700; word-break:break-word; }

            .ticket-section { border:1px solid #d9dfe9; border-radius:8px; margin-bottom:10px; overflow:hidden; }
            .ticket-section .head { background:#f8fafc; border-bottom:1px solid #d9dfe9; padding:8px 10px; font-size:13px; font-weight:700; }
            .ticket-section .body { padding:10px; }
            .ticket-description { white-space:pre-wrap; line-height:1.45; }
            .ticket-secondary-card { border:1px solid #d9dfe9; border-radius:6px; background:#f8fafc; padding:8px; margin-bottom:8px; }
            .ticket-secondary-date { font-size:11px; color:#64748b; margin-top:6px; }

            .ticket-print-gallery { display:flex; flex-flow:row wrap; gap:6px; }
            .ticket-print-item { font-size:0; line-height:0; }
            .ticket-print-img { width:119px; max-height:55px; object-fit:cover; border:1px solid #d9dfe9; border-radius:4px; background:#fff; }

            @media (max-width: 800px) {
                .ticket-grid { grid-template-columns:1fr; }
                .ticket-print-gallery { grid-template-columns:repeat(3, minmax(0, 1fr)); }
            }

            @media print {
                @page { size:auto; margin:10mm; }
                html, body { background:#fff !important; }
                #debug-panel, #debug-panel *, .offcanvas, .offcanvas-backdrop { display:none !important; visibility:hidden !important; }
                a[href]:after { content:none !important; }
                a[href] { color:inherit !important; text-decoration:none !important; }
                .ticket-print-item::before,
                .ticket-print-item::after { content:none !important; display:none !important; }
                .ticket-print-item img { display:block; }
                .ticket-section, .ticket-header, .ticket-card, .ticket-print-item, .ticket-secondary-card { break-inside:avoid-page; page-break-inside:avoid; }
            }
        </style>";
    }

    private function montarScriptImpressao()
    {
        return "
        <script>
            (function() {
                var startPrint = function() {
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
                    startPrint();
                } else {
                    window.addEventListener('load', startPrint, { once: true });
                }
            })();
        </script>";
    }

    private function montarCabecalho(array $dados_chamado)
    {
        $titulo = $this->h($dados_chamado['titulo'] ?: 'Sem titulo');
        $abertura = $this->h($this->formatarDataHora($dados_chamado['abertura']));

        return "
            <div class='ticket-header'>
                <h3 class='ticket-title'>{$titulo}</h3>
                <div class='ticket-subtitle'>Abertura em {$abertura}</div>
            </div>";
    }

    private function montarGradeMeta(array $dados_chamado)
    {
        $usuario = $this->h($dados_chamado['nome'] ?: '-');
        $maquina = $this->h($dados_chamado['nome_maquina'] ?: '-');
        $sigla_setor = $this->h($dados_chamado['sigla_setor'] ?: '-');
        $nome_setor = $this->h($dados_chamado['nome_setor'] ?: '-');

        return "
            <div class='ticket-grid'>
                <div class='ticket-card'><div class='label'>Usuário</div><div class='value'>{$usuario}</div></div>
                <div class='ticket-card'><div class='label'>Máquina</div><div class='value'>{$maquina}</div></div>
                <div class='ticket-card'><div class='label'>Sigla do setor</div><div class='value'>{$sigla_setor}</div></div>
                <div class='ticket-card'><div class='label'>Nome do setor</div><div class='value'>{$nome_setor}</div></div>
            </div>";
    }

    private function montarCardDescricao($descricao)
    {
        $texto = trim((string) $descricao) === '' ? '-' : $this->h($descricao);
        return "
            <div class='ticket-section'>
                <div class='head'>Descrição do chamado</div>
                <div class='body'><div class='ticket-description'>{$texto}</div></div>
            </div>";
    }

    private function montarCardDescricaoSecundaria($descricaosecun, $historico_bruto = '')
    {
        $entradas_historico = $this->processarEntradasHistoricoSecundario($historico_bruto);
        $descricoes = $this->processarDescricoesSecundarias($descricaosecun);
        $conteudo = "<div class='ticket-description'>-</div>";

        if (!empty($entradas_historico))
        {
            $itens = '';
            foreach ($entradas_historico as $entrada)
            {
                $texto = $this->h($entrada['texto']);
                $data = $this->h($this->formatarDataHora($entrada['criado_em']));
                $autor = $this->h($entrada['usuario'] !== '' ? $entrada['usuario'] : 'Não informado');
                $itens .= "<div class='ticket-secondary-card'><div class='ticket-description'>{$texto}</div><div class='ticket-secondary-date'>Criado em {$data} por {$autor}</div></div>";
            }
            $conteudo = $itens;
        }
        else if (!empty($descricoes))
        {
            $itens = '';
            foreach ($descricoes as $descricao)
            {
                $itens .= "<div class='ticket-secondary-card'><div class='ticket-description'>" . $this->h($descricao) . "</div></div>";
            }
            $conteudo = $itens;
        }

        return "
            <div class='ticket-section'>
                <div class='head'>Descrição secundária</div>
                <div class='body'>{$conteudo}</div>
            </div>";
    }

    private function montarCardPrint(array $caminhos_print)
    {
        if (empty($caminhos_print))
        {
            return "
                <div class='ticket-section'>
                    <div class='head'>Print</div>
                    <div class='body'><div class='ticket-description'>Nenhuma imagem vinculada a este chamado.</div></div>
                </div>";
        }

        $itens = '';
        foreach ($caminhos_print as $caminho_print)
        {
            $imagem = $this->h($caminho_print);
            $itens .= "<div class='ticket-print-item'><img class='ticket-print-img' src='{$imagem}' alt='Print do chamado'></div>";
        }

        return "
            <div class='ticket-section'>
                <div class='head'>Print</div>
                <div class='body'><div class='ticket-print-gallery'>{$itens}</div></div>
            </div>";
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
                $origem = preg_split("/\r\n|\n|\r/", $texto_bruto);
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
            $texto = is_array($item) ? trim((string) ($item['texto'] ?? ($item['descricao'] ?? ''))) : trim((string) $item);
            if ($texto !== '')
            {
                $descricoes[] = $texto;
            }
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

    private function formatarDataHora($valor)
    {
        $texto = trim((string) $valor);
        if ($texto === '')
        {
            return '-';
        }

        $timestamp = strtotime($texto);
        if ($timestamp === false)
        {
            return $texto;
        }

        return date('d/m/Y H:i', $timestamp);
    }

    private function h($valor)
    {
        return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
    }
}
