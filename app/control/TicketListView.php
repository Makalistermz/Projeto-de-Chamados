<?php 
use Adianti\Control\TPage;
use Adianti\Database\TTransaction;
use Adianti\Database\TRepository;
use Adianti\Registry\TSession;
use Adianti\Widget\Base\TElement;
use Adianti\Widget\Datagrid\TDataGrid;
use Adianti\Widget\Datagrid\TDataGridColumn;
use Adianti\Widget\Container\TVBox;
use Adianti\Widget\Dialog\TMessage;
use Adianti\Widget\Util\TXMLBreadCrumb;

    class TicketListView extends TPage
    {
        private $datagrid;
        
        private function resolverArquivoImagem($valor)
        {
            if (empty($valor))
            {
                return null;
            }
            
            $valor_bruto = (string) $valor;
            $decodificado = json_decode(urldecode($valor_bruto), true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decodificado))
            {
                if (!empty($decodificado['fileName']))
                {
                    $valor_bruto = $decodificado['fileName'];
                }
                else if (isset($decodificado[0]))
                {
                    $primeiro = $decodificado[0];
                    if (is_array($primeiro) && !empty($primeiro['fileName']))
                    {
                        $valor_bruto = $primeiro['fileName'];
                    }
                    else
                    {
                        $valor_bruto = (string) $primeiro;
                    }
                }
            }
            
            $arquivo = basename($valor_bruto);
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
        
        private function usuarioPodeAbrirChamado($chamado)
        {
            $ids_grupo = (array) TSession::getValue('usergroupids');
            $usuario_login = (string) TSession::getValue('login');
            $usuario = (string) TSession::getValue('username');
            
            
            if (in_array(1, $ids_grupo) || $usuario_login === 'admin')
            {
                return true;
            }
            
            return (string) ($chamado->nome ?? '') === $usuario;
        }

        public function __construct()
        {
            parent::__construct();

            $box = new TVBox;

            $box->add(new TXMLBreadCrumb('menu.xml', __CLASS__));

            $this->datagrid = new TDataGrid;
            $this->datagrid->style = 'width: 100%';

            $col_maquina = new TDataGridColumn('nome_maquina', 'Máquina', 'center');
            $col_nome = new TDataGridColumn('nome', 'Nome', 'center');
            $col_id = new TDataGridColumn('id', 'ID', 'center');
            $col_titulo = new TDataGridColumn('titulo', 'Título', 'center');
            $col_descricao = new TDataGridColumn('descricao', 'Descrição', 'center');
            $col_print = new TDataGridColumn('print', 'Print', 'center');

            $this->datagrid->addColumn($col_id);
            $this->datagrid->addColumn($col_maquina);
            $this->datagrid->addColumn($col_nome);
            $this->datagrid->addColumn($col_titulo);
            $this->datagrid->addColumn($col_descricao);
            $this->datagrid->addColumn($col_print); 
            $this->datagrid->createModel();

            $box->style = 'width: 100%; max-width: 100%';

            $box->add($this->datagrid);
            $box->add($this->H1);

            parent::add($box);

            $col_print->setTransformer(function($valor){
                $caminho = $this->resolverArquivoImagem($valor);
                if ($caminho)
                {
                    return "<a href='{$caminho}' target='_blank'><img src='{$caminho}' width='80'></a>";
                }
                return '-';
            });
            
            $this->onReload();
        }

        public function onReload()
        {
            try
            {
                $this->datagrid->clear();
                TTransaction::open('database');

                $repository = new TRepository('chamados');
                $chamados = $repository->load();

                if ($chamados)
                {
                    foreach ($chamados as $chamado)
                    {
                        $linha = $this->datagrid->addItem($chamado);
                        if ($this->usuarioPodeAbrirChamado($chamado))
                        {
                            $linha->{'href'} = "index.php?class=TicketDetailWindow&id={$chamado->id}";
                            $linha->{'generator'} = 'adianti';
                            $linha->{'style'} = trim((string) ($linha->{'style'} ?? '') . ';cursor:pointer;');
                        }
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
    }
?>
