<?php 

use Adianti\Control\TPage;
use Adianti\Control\TAction;
use Adianti\Core\AdiantiCoreApplication;
use Adianti\Database\TCriteria;
use Adianti\Database\TFilter;
use Adianti\Database\TRepository;
use Adianti\Database\TTransaction;
use Adianti\Registry\TSession;
use Adianti\Widget\Base\TElement;
use Adianti\Wrapper\BootstrapFormBuilder;
use Adianti\Widget\Container\TVBox;
use Adianti\Widget\Datagrid\TDataGrid;
use Adianti\Widget\Datagrid\TDataGridColumn;
use Adianti\Widget\Dialog\TMessage;
use Adianti\Widget\Form\TCombo;
use Adianti\Widget\Util\TPageStep;
use Adianti\Widget\Util\TXMLBreadCrumb;

class TicketFollowUpView extends TPage
{
    const PREF_STEPS   = 'ticket_followup_steps';
    const PREF_CURRENT = 'ticket_followup_current';
    const PREF_TICKET_STEPS = 'ticket_followup_ticket_steps';

    private $etapas;
    private $formulario_passo_chamado;
    private $datagrid;
    private $passos = [];
    private $passo_atual;
    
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
    
    function __construct()
    {
        parent::__construct();
        
        list($passos, $atual) = $this->carregarConfiguracaoPassos();
        $this->passos = $passos;
        $this->passo_atual = $atual;
        
        $this->etapas = new TPageStep;
        foreach ($passos as $passo)
        {
            $this->etapas->addItem($passo);
        }
        $this->etapas->select($atual);

        $vbox = new TVBox;
        $vbox->style = 'width: 100%';
        $vbox->add(new TXMLBreadCrumb('menu.xml', __CLASS__));
        
        $vbox->add($this->etapas);
        
        if ($this->usuarioPodeEditarPassos())
        {
            $this->montarFormularioPassoChamado();
            $vbox->add($this->formulario_passo_chamado);
        }
        
        $this->montarGradeChamados();
        $this->carregarChamados();

        if (!$this->usuarioPodeEditarPassos())
            {
                $h2 = new TElement('h2');
                $h2->style = 'font-size: 19px; font-weight: bolder; margin-top: 40px;';
                $h2->add('Clique no ticket para adicionar um print e AnyDesk!');
                $vbox->add($h2);
            }

        $vbox->add($this->datagrid);
        
        parent::add($vbox);
    }
    
    private function usuarioPodeEditarPassos()
    {
        $ids_grupo = (array) TSession::getValue('usergroupids');
        $usuario_login     = (string) TSession::getValue('login');
        
        return in_array(1, $ids_grupo) || $usuario_login === 'admin';
    }
    
    private function montarFormularioPassoChamado()
    {
        $this->formulario_passo_chamado = new BootstrapFormBuilder('form_ticket_followup_ticket_step');
        $this->formulario_passo_chamado->setFormTitle('Salvar passo do ticket');
        
        $chamado_id = new TCombo('ticket_id');
        $passo_chamado = new TCombo('ticket_step');
        
        $chamado_id->setSize('100%');
        $passo_chamado->setSize('100%');
        
        $chamados = $this->carregarChamadosVisiveis();
        $itens_chamado = [];
        foreach ($chamados as $chamado)
        {
            $titulo = trim((string) ($chamado->titulo ?? ''));
            $titulo = ($titulo !== '') ? $titulo : 'Sem titulo';
            $itens_chamado[$chamado->id] = '#' . $chamado->id . ' - ' . $titulo;
        }
        
        $chamado_id->addItems($itens_chamado);
        
        $itens_passo = [];
        foreach ($this->passos as $nome_passo)
        {
            $itens_passo[$nome_passo] = $nome_passo;
        }
        $passo_chamado->addItems($itens_passo);
        $passo_chamado->setValue($this->passo_atual);
        
        $data = new stdClass;
        if (!empty($itens_chamado))
        {
            $keys = array_keys($itens_chamado);
            $data->ticket_id = reset($keys);
        }
        $data->ticket_step = $this->passo_atual;
        $this->formulario_passo_chamado->setData($data);
        
        $this->formulario_passo_chamado->addFields(['Ticket'], [$chamado_id]);
        $this->formulario_passo_chamado->addFields(['Passo'], [$passo_chamado]);
        $this->formulario_passo_chamado->addAction('Salvar passo do ticket', new TAction([$this, 'onSalvarPassoChamado']), 'fa:save');
    }
    
    private function carregarChamadosVisiveis()
    {
        try
        {
            TTransaction::open('database');
            
            $criterio = new TCriteria;
            if (!$this->usuarioPodeEditarPassos())
            {
                $criterio->add(new TFilter('nome', '=', TSession::getValue('username')));
            }
            $criterio->setProperty('order', 'id desc');
            
            $repositorio = new TRepository('chamados');
            $chamados = $repositorio->load($criterio);
            
            TTransaction::close();
            
            return $chamados ?: [];
        }
        catch (Exception $e)
        {
            TTransaction::rollback();
            return [];
        }
    }
    
    private function carregarConfiguracaoPassos()
    {
        $passos_padrao = ['Abertura', 'Em andamento', 'Concluido'];
        $passos = $passos_padrao;
        $atual = $passos_padrao[0];
        
        try
        {
            TTransaction::open('permission');
            
            $pref_passos = SystemPreference::find(self::PREF_STEPS);
            $atual_pref_id = $this->obterIdPrefAtualPorUsuario((string) TSession::getValue('username'));
            $atual_pref = SystemPreference::find($atual_pref_id);
            if (!$atual_pref)
            {
                $atual_pref = SystemPreference::find(self::PREF_CURRENT);
            }
            
            if ($pref_passos && !empty($pref_passos->value))
            {
                $decodificado = json_decode($pref_passos->value, true);
                if (is_array($decodificado) && count($decodificado) === 3)
                {
                    $passos = array_values($decodificado);
                }
            }
            
            if ($atual_pref && !empty($atual_pref->value))
            {
                $atual = $atual_pref->value;
            }
            
            if (!in_array($atual, $passos))
            {
                $atual = $passos[0];
            }
            
            TTransaction::close();
        }
        catch (Exception $e)
        {
            TTransaction::rollback();
        }
        
        return [$passos, $atual];
    }

    private function sanitizarChavePreferencia($valor)
    {
        $valor = trim((string) $valor);
        if ($valor === '')
        {
            return 'global';
        }
        
        return preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', mb_strtolower($valor));
    }

    private function obterIdPrefAtualPorUsuario($usuario)
    {
        return self::PREF_CURRENT . '_' . $this->sanitizarChavePreferencia($usuario);
    }
    
    public function onReload()
    {
        AdiantiCoreApplication::loadPage(__CLASS__, '', ['register_state' => 'false']);
    }
    
    private function carregarMapaPassosChamado()
    {
        try
        {
            TTransaction::open('permission');
            
            $mapa_passos = [];
            $pref = SystemPreference::find(self::PREF_TICKET_STEPS);
            if ($pref && !empty($pref->value))
            {
                $decodificado = json_decode($pref->value, true);
                if (is_array($decodificado))
                {
                    $mapa_passos = $decodificado;
                }
            }
            
            TTransaction::close();
            
            return $mapa_passos;
        }
        catch (Exception $e)
        {
            TTransaction::rollback();
            return [];
        }
    }
    
    private function salvarMapaPassosChamado(array $mapa_passos)
    {
        $pref = SystemPreference::find(self::PREF_TICKET_STEPS);
        if (!$pref)
        {
            $pref = new SystemPreference;
            $pref->id = self::PREF_TICKET_STEPS;
        }
        
        $pref->value = json_encode($mapa_passos);
        $pref->store();
    }
    
    public function onSalvarPassoChamado($param)
    {
        try
        {
            if (!$this->usuarioPodeEditarPassos())
            {
                throw new Exception('Apenas administradores podem alterar o passo dos tickets.');
            }
            
            $chamado_id = (int) ($param['ticket_id'] ?? 0);
            $passo_chamado = trim((string) ($param['ticket_step'] ?? ''));
            
            if ($chamado_id <= 0)
            {
                throw new Exception('Selecione um ticket.');
            }
            
            if (!in_array($passo_chamado, $this->passos))
            {
                throw new Exception('Selecione um passo válido.');
            }
            
            TTransaction::open('database');
            $chamado = new chamados($chamado_id);
            $dono_chamado = (string) ($chamado->nome ?? '');
            
            if (!$this->usuarioPodeEditarPassos() && $chamado->nome !== TSession::getValue('username'))
            {
                throw new Exception('Você não tem permissão para alterar este ticket.');
            }
            
            TTransaction::close();
            
            $mapa_passos = $this->carregarMapaPassosChamado();
            
            TTransaction::open('permission');
            $mapa_passos[$chamado_id] = $passo_chamado;
            $this->salvarMapaPassosChamado($mapa_passos);
            
            $atual_pref = SystemPreference::find($this->obterIdPrefAtualPorUsuario($dono_chamado));
            if (!$atual_pref)
            {
                $atual_pref = new SystemPreference;
                $atual_pref->id = $this->obterIdPrefAtualPorUsuario($dono_chamado);
            }
            $atual_pref->value = $passo_chamado;
            $atual_pref->store();

            $id_pref_usuario_logado = $this->obterIdPrefAtualPorUsuario((string) TSession::getValue('username'));
            if ($id_pref_usuario_logado !== $atual_pref->id)
            {
                $pref_usuario_logado = SystemPreference::find($id_pref_usuario_logado);
                if (!$pref_usuario_logado)
                {
                    $pref_usuario_logado = new SystemPreference;
                    $pref_usuario_logado->id = $id_pref_usuario_logado;
                }
                $pref_usuario_logado->value = $passo_chamado;
                $pref_usuario_logado->store();
            }
            
            TTransaction::close();
            
            new TMessage('info', 'Passo do ticket atualizado com sucesso.', new TAction([__CLASS__, 'onReload']));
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
    
    private function montarGradeChamados()
    {

        $this->datagrid = new TDataGrid;
        $this->datagrid->style = 'width: 100%; margin-top: 10px;';
        
        $col_id = new TDataGridColumn('id', 'ID', 'center', '10%');
        $col_titulo = new TDataGridColumn('titulo', 'Título', 'center', '20%');
        $col_descricao = new TDataGridColumn('descricao', 'Descrição', 'center', '50%');
        $col_passo = new TDataGridColumn('ticket_step', 'Passo', 'center', '15%');
        $col_print = new TDataGridColumn('print', 'Print', 'center', '20%');

        
        $col_print->setTransformer(function ($valor) {
            $caminhos = $this->resolverArquivosImagem($valor);
            if (empty($caminhos))
            {
                return '-';
            }
            
            $caminho = $caminhos[0];
            return "<a href='{$caminho}' target='_blank'><img src='{$caminho}' width='80'></a>";
        });
        
        $this->datagrid->addColumn($col_id);
        $this->datagrid->addColumn($col_titulo);
        $this->datagrid->addColumn($col_descricao);
        $this->datagrid->addColumn($col_passo);
        $this->datagrid->addColumn($col_print);
        $this->datagrid->createModel();
    }
    
    private function carregarChamados()
    {
        try
        {
            TTransaction::open('database');
            
            $criterio = new TCriteria;
            if (!$this->usuarioPodeEditarPassos())
            {
                $criterio->add(new TFilter('nome', '=', TSession::getValue('username')));
            }
            
            $repositorio = new TRepository('chamados');
            $chamados = $repositorio->load($criterio);
            $mapa_passos = $this->carregarMapaPassosChamado();
            
            if ($chamados)
            {
                foreach ($chamados as $chamado)
                {
                    $chamado->ticket_step = $mapa_passos[$chamado->id] ?? $this->passo_atual;
                    $linha = $this->datagrid->addItem($chamado);
                    $linha->{'href'} = "index.php?class=TicketDetailWindow&id={$chamado->id}";
                    $linha->{'generator'} = 'adianti';
                    $linha->{'style'} = trim((string) ($linha->{'style'} ?? '') . ';cursor:pointer;');
                }
            }
            
            TTransaction::close();
        }
        catch (Exception $e)
        {
            TTransaction::rollback();
            new TMessage('error', $e->getMessage());
        }
    }
}
?>
