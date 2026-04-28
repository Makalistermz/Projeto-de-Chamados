<?php

use Adianti\Core\AdiantiCoreApplication;
use Adianti\Control\TAction;
use Adianti\Control\TPage;
use Adianti\Database\TCriteria;
use Adianti\Database\TFilter;
use Adianti\Database\TRepository;
use Adianti\Database\TTransaction;
use Adianti\Database\TConnection;
use Adianti\Widget\Container\TVBox;
use Adianti\Widget\Container\TPanelGroup;
use Adianti\Widget\Container\TTable;
use Adianti\Widget\Chart\TBarChart;
use Adianti\Widget\Chart\TPieChart;
use Adianti\Widget\Chart\TNumericIndicator;
use Adianti\Widget\Datagrid\TDataGrid;
use Adianti\Widget\Datagrid\TDataGridColumn;
use Adianti\Widget\Datagrid\TPageNavigation;
use Adianti\Widget\Dialog\TMessage;
use Adianti\Widget\Dialog\TToast;
use Adianti\Widget\Dialog\TQuestion;
use Adianti\Widget\Form\TButton;
use Adianti\Widget\Form\TCombo;
use Adianti\Widget\Form\TEntry;
use Adianti\Widget\Form\TForm;
use Adianti\Widget\Form\TLabel;
use Adianti\Widget\Util\TXMLBreadCrumb;
use Adianti\Wrapper\BootstrapDatagridWrapper;

class StockManager extends TPage
{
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

    private $formulario;
    private $gradeDados;
    private $navegacaoPagina;
    private $containerGraficos;
    private $indicador1;
    private $indicador2;
    private $indicador3;
    private $indicador4;
    private $botaoTabelaResumo;
    private $carregado;

    public function __construct()
    {
        parent::__construct();

        $this->garantirTabela();

        $this->formulario = new TForm('form_stock_manager');

        $nome_item = new TCombo('nome_item');
        $nome_item->setSize(260);
        $nome_item->addItems(array_combine(self::ITENS_PREDEFINIDOS, self::ITENS_PREDEFINIDOS));
        
        $quantidade = new TEntry('quantidade');
        $quantidade->setSize(80);
        $quantidade->setValue(1);
        $quantidade->disableAutoComplete();

        $tabela_formulario = new TTable;
        $linha = $tabela_formulario->addRow();
        $linha->addCell(new TLabel('Item'));
        $linha->addCell($nome_item);
        $linha->addCell(new TLabel('Quantidade'));
        $linha->addCell($quantidade);

        $botao_adicionar = new TButton('adicionar');
        $botao_adicionar->setAction(new TAction([$this, 'aoAdicionarItem']), 'Adicionar item');
        $botao_adicionar->setImage('fa:plus green');
        $linha->addCell($botao_adicionar);
        
        $botao_remover = new TButton('remover');
        $botao_remover->setAction(new TAction([$this, 'aoRemoverItem']), 'Remover item');
        $botao_remover->setImage('far:trash-alt red');
        $linha->addCell($botao_remover);
        
        $botao_resetar_saida = new TButton('reset_saida');
        $botao_resetar_saida->setAction(new TAction([$this, 'confirmarReset']), 'Resetar saída');
        $botao_resetar_saida->setImage('fa:undo orange');
        $linha->addCell($botao_resetar_saida);

        $this->botaoTabelaResumo = new TButton('mostrar_tabela_resumo');
        $this->botaoTabelaResumo->setAction(new TAction([__CLASS__, 'onMostrarTabelaResumo']), 'Mostrar tabela');
        $this->botaoTabelaResumo->setImage('fa:table blue');

        $this->indicador1 = new TNumericIndicator;
        $this->indicador1->setTitle('Total no  estoque');
        $this->indicador1->setValue(0);
        $this->indicador1->setIcon('fas fa-boxes');
        $this->indicador1->style = 'margin-top: 10px !important;';
        $this->indicador1->setColor('#2c3e50');
        $this->indicador1->setNumericMask(0, ',', '.');

        $this->indicador2 = new TNumericIndicator;
        $this->indicador2->setTitle('Total de saídas');
        $this->indicador2->setValue(0);
        $this->indicador2->setIcon('fas fa-sign-out-alt');
        $this->indicador2->style = 'margin-top: 10px !important;';
        $this->indicador2->setColor('#2980b9');
        $this->indicador2->setNumericMask(0, ',', '.');

        $this->indicador3 = new TNumericIndicator;
        $this->indicador3->setTitle('Itens em falta');
        $this->indicador3->setValue(0);
        $this->indicador3->setIcon('fas fa-exclamation-triangle');
        $this->indicador3->style = 'margin-top: 10px !important;';
        $this->indicador3->setColor('#c0392b');
        $this->indicador3->setNumericMask(0, ',', '.');

        $this->indicador4 = new TNumericIndicator;
        $this->indicador4->setTitle('Poucos itens');
        $this->indicador4->setValue(0);
        $this->indicador4->setIcon('fas fa-exclamation-circle');
        $this->indicador4->style = 'margin-top: 10px !important;';
        $this->indicador4->setColor('#f39c12');
        $this->indicador4->setNumericMask(0, ',', '.');

        $this->indicador1->class = 'indicador-3d';
        $this->indicador2->class = 'indicador-3d';
        $this->indicador3->class = 'indicador-3d indicador-critico';
        $this->indicador4->class = 'indicador-3d indicador-aviso';

        $this->formulario->add($tabela_formulario);
        $this->formulario->setFields([$nome_item, $quantidade, $botao_adicionar, $botao_remover, $botao_resetar_saida, $this->botaoTabelaResumo]);

        $this->gradeDados = new BootstrapDatagridWrapper(new TDataGrid);
        $this->gradeDados->style = 'width:100%';

        $coluna_id = new TDataGridColumn('id', 'ID', 'center', '10%');
        $coluna_nome = new TDataGridColumn('nome_item', 'Nome do item', 'center', '45%');
        $coluna_estoque = new TDataGridColumn('stock', 'Estoque', 'center', '20%');
        $coluna_data = new TDataGridColumn('ultima_vez_adicionado', 'Última vez adicionado', 'center', '25%');

        $coluna_estoque->setTransformer(function ($valor) {
            $estoque = (int) $valor;

            if ($estoque === 0)
            {
                return "<span style='color:#d32f2f; font-weight:bold;'>{$estoque}</span>";
            }

            if ($estoque >= 1 && $estoque <= 3)
            {
                return "<span style='color:#f57c00; font-weight:bold;'>{$estoque}</span>";
            }

            if ($estoque >= 4) {
                return "<span style='color:green; font-weight:bold;'>{$estoque}</span>";
            }

            return $estoque;
        });

        $this->gradeDados->addColumn($coluna_id);
        $this->gradeDados->addColumn($coluna_nome);
        $this->gradeDados->addColumn($coluna_estoque);
        $this->gradeDados->addColumn($coluna_data);
        $this->gradeDados->createModel();

        $coluna_data->setTransformer(function($value) {
            if (empty($value)) return "---";
            $data = date('d/m/Y H:i', strtotime($value));
            return "<i class='far fa-clock' style='color: #666'></i> {$data}";
        });

        $this->navegacaoPagina = new TPageNavigation;
        $this->navegacaoPagina->setAction(new TAction([$this, 'onReload']));
        $this->navegacaoPagina->setWidth($this->gradeDados->getWidth());

        $container_principal = new TVBox;
        $container_principal->style = 'width: 100%';

        $style = "
            <style>
                @keyframes pulse-red {
                    0%   { outline: 0px solid rgba(192, 57, 43, 0.7); filter: drop-shadow(0 0 0px rgba(192, 57, 43, 0.7)); }

                    70%  { outline: 3px solid rgba(192, 57, 43, 0);   filter: drop-shadow(0 0 15px rgba(192, 57, 43, 0.8)); }

                    100% { outline: 0px solid rgba(192, 57, 43, 0);   filter: drop-shadow(0 0 0px rgba(192, 57, 43, 0)); }
                }

                .indicador-3d {
                    perspective: 1000px;
                    transition: all 0.3s ease;
                }

                .indicador-3d .card {
                    transform-style: preserve-3d;
                    transition: transform 0.1s ease;
                    border: 1px solid rgba(255,255,255,0.2) !important;
                    backdrop-filter: blur(5px);
                    box-shadow: 0 15px 35px rgba(0,0,0,0.2);
                }

                .indicador-3d .card:hover {
                    filter: brightness(1.15) saturate(1.2);
                    transition: filter 0.3s ease;
                }

                .indicador-3d:hover i {
                    transform: translateZ(50px) scale(1.2);
                    text-shadow: 0 10px 20px rgba(0,0,0,0.3);
                }

                .pulsar-critico .card {
                    animation: pulse-red 2.3s infinite !important;
                    border: 2px solid #c0392b !important;
                    box-shadow: none !important;
                }
            </style>
        ";

        $js = "
                <script>
                    function aplicarEfeito3D() {
                        document.querySelectorAll('.indicador-3d').forEach(card => {
                            card.addEventListener('mousemove', e => {
                                let el = card.querySelector('.card');
                                if (!el) return;
                                let rect = card.getBoundingClientRect();
                                let x = e.clientX - rect.left;
                                let y = e.clientY - rect.top;
                                let rotateX = ((y / rect.height) - 0.5) * -20;
                                let rotateY = ((x / rect.width) - 0.5) * 20;
                                el.style.transform = 'rotateX(' + rotateX + 'deg) rotateY(' + rotateY + 'deg)';
                            });

                        card.addEventListener('mouseleave', e => {
                            let el = card.querySelector('.card');
                            if (el) el.style.transform = 'rotateX(0deg) rotateY(0deg)';
                        });
                        });
                    }

                    function checkStock() {
                        document.querySelectorAll('.indicador-critico, .indicador-aviso').forEach(card => {
                            let spanNumero = card.querySelector('span.info-box-number');
                            let valor = spanNumero ? (parseInt(spanNumero.innerText.replace(/\D/g, '')) || 0) : 0;

                        if (valor > 0) {
                            card.classList.add('pulsar-critico');
                        } else {
                            card.classList.remove('pulsar-critico');
                        }
                        });
                    }
                    
                    setTimeout(() => {
                        aplicarEfeito3D();

                        document.querySelectorAll('.indicador-critico, .indicador-aviso').forEach(card => {
                            console.log('HTML do card:', card.innerHTML);
                            console.log('innerText do card:', card.innerText);
                        });
    
                    checkStock();
                    }, 500);

                </script>
        ";

        try
        {
            $container_principal->add(new TXMLBreadCrumb('menu.xml', __CLASS__));
        }
        catch (Exception $e)
        {
            //a
        }

        $container_principal->add($this->formulario);

        $tabela_indicadores = new TTable;
        $tabela_indicadores->style = 'width:100%; table-layout:fixed;';
        $linha_indicadores = $tabela_indicadores->addRow();
        $celula_indicador1 = $linha_indicadores->addCell($this->indicador1);
        $celula_indicador2 = $linha_indicadores->addCell($this->indicador2);
        $celula_indicador3 = $linha_indicadores->addCell($this->indicador3);
        $celula_indicador4 = $linha_indicadores->addCell($this->indicador4);
        $celula_indicador1->style = 'width:25%; vertical-align:top; padding-right:5px;';
        $celula_indicador2->style = 'width:25%; vertical-align:top; padding-left:5px; padding-right:5px;';
        $celula_indicador3->style = 'width:25%; vertical-align:top; padding-right:5px; padding-left:5px;';
        $celula_indicador4->style = 'width:25%; vertical-align:top; padding-left:5px;';

        $container_principal->add($tabela_indicadores);
        $container_principal->add(TPanelGroup::pack('', $this->gradeDados, $this->navegacaoPagina));
        
        $this->containerGraficos = new TVBox;
        $this->containerGraficos->style = 'width: 100%';
        $container_principal->add($this->containerGraficos);

        $container_principal->add($style);
        $container_principal->add($js);

        parent::add($container_principal);
    }
    
    private function renderizarGraficosPizza($itens, $historicoReset, $mostrarTabela = false)
    {
        $grafico_estoque = new TBarChart;
        $grafico_estoque->setTitle('Distribuição do estoque por item');
        $grafico_estoque->setHeight(320);
        $grafico_estoque->setYLabel('Quantidade');
        
        $grafico_saida = new TPieChart;
        $grafico_saida->setTitle('Distribuição de saída por item');
        $grafico_saida->setHeight(320);
        
        $tem_dados_estoque = false;
        $tem_dados_saida = false;
        $rotulos_estoque = [];
        $dados_estoque = [];
        
        if ($itens)
        {
            foreach ($itens as $item)
            {
                $estoque = (int) $item->stock;
                $saida = (int) ($item->total_saida ?? 0);
                
                if ($estoque > 0)
                {
                    $rotulos_estoque[] = (string) $item->nome_item;
                    $dados_estoque[] = $estoque;
                    $tem_dados_estoque = true;
                }
                
                if ($saida > 0)
                {
                    $grafico_saida->addSlice((string) $item->nome_item, $saida);
                    $tem_dados_saida = true;
                }
            }
        }
        
        
        if (!$tem_dados_estoque)
        {
            $rotulos_estoque[] = 'Sem dados';
            $dados_estoque[] = 0;
        }
        
        $grafico_estoque->setXLabels($rotulos_estoque);
        $grafico_estoque->addDataset('Estoque', $dados_estoque);
        
        if (!$tem_dados_saida)
        {
            $grafico_saida->addSlice('Sem dados', 1);
        }
        
        $painel_estoque = TPanelGroup::pack('', $grafico_estoque);
        $painel_saida = TPanelGroup::pack('', $grafico_saida);
        
        $tabela_graficos = new TTable;
        $tabela_graficos->style = 'width:100%; table-layout:fixed;';
        $linha_graficos = $tabela_graficos->addRow();
        $celula_estoque = $linha_graficos->addCell($painel_estoque);
        $celula_saida = $linha_graficos->addCell($painel_saida);
        $celula_estoque->style = 'width:50%; vertical-align:top; padding-right:5px;';
        $celula_saida->style = 'width:50%; vertical-align:top; padding-left:5px;';

        $this->botaoTabelaResumo->setAction(new TAction([__CLASS__, 'onMostrarTabelaResumo'], [
            'mostrar_tabela' => $mostrarTabela ? 1 : 0,
        ]), $mostrarTabela ? 'Ocultar resultado' : 'Ver resultado mensal');

        if ($mostrarTabela)
        {
            $this->botaoTabelaResumo->setImage('fa:table red');
        }
        else
        {
            $this->botaoTabelaResumo->setImage('fa:table blue');
        }

        $tabela_botao = new TTable;
        $tabela_botao->style = 'width:100%; margin-top:10px;';
        $linha_botao = $tabela_botao->addRow();
        $linha_botao->addCell($this->botaoTabelaResumo);

        $tabela_item = null;
        if ($mostrarTabela)
        {
            $datagrid_historico = new BootstrapDatagridWrapper(new TDataGrid);
            $datagrid_historico->style = 'width:100%; margin-top:10px;';

            $coluna_id = new TDataGridColumn('id', 'ID', 'center', '25%');
            $coluna_estoque_historico = new TDataGridColumn('total_estoque', 'Total em estoque', 'center', '25%');
            $coluna_saida_historico = new TDataGridColumn('total_saida', 'Total de saídas', 'center', '25%');
            $coluna_data_historico = new TDataGridColumn('data_reset_formatada', 'Data do reset', 'center', '25%');

            $datagrid_historico->addColumn($coluna_id);
            $datagrid_historico->addColumn($coluna_estoque_historico);
            $datagrid_historico->addColumn($coluna_saida_historico);
            $datagrid_historico->addColumn($coluna_data_historico);
            $datagrid_historico->createModel();

            if ($historicoReset)
            {
                foreach ($historicoReset as $registro)
                {
                    $item_historico = new stdClass;
                    $item_historico->id = (int) $registro['id'];
                    $item_historico->total_estoque = (int) $registro['total_estoque'];
                    $item_historico->total_saida = (int) $registro['total_saida'];
                    $item_historico->data_reset_formatada = date('d/m/Y H:i', strtotime((string) $registro['data_reset']));
                    $datagrid_historico->addItem($item_historico);
                }
            }
            else
            {
                $item_historico = new stdClass;
                $item_historico->id = '-';
                $item_historico->total_estoque = '-';
                $item_historico->total_saida = '-';
                $item_historico->data_reset_formatada = 'Nenhum reset registrado';
                $datagrid_historico->addItem($item_historico);
            }

            $tabela_item = TPanelGroup::pack('', $datagrid_historico);
        }
        
        $this->containerGraficos->clearChildren();
        $this->containerGraficos->add($tabela_graficos);
        $this->containerGraficos->add($tabela_botao);
        if ($tabela_item)
        {
            $this->containerGraficos->add($tabela_item);
        }
    }

    private function garantirTabela()
    {
        $conexao = TConnection::open('estoque');
        $driver = $conexao->getAttribute(PDO::ATTR_DRIVER_NAME);

        if ($driver === 'mysql')
        {
            $comando_sql = "CREATE TABLE IF NOT EXISTS estoque (\n"
                . "id INT AUTO_INCREMENT PRIMARY KEY,\n"
                . "nome_item VARCHAR(255) NOT NULL,\n"
                . "ultima_vez_adicionado DATETIME NOT NULL,\n"
                . "stock INT NOT NULL DEFAULT 0,\n"
                . "total_saida INT NOT NULL DEFAULT 0,\n"
                . "UNIQUE KEY uk_nome_item (nome_item)\n"
                . ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

            $comando_sql_historico = "CREATE TABLE IF NOT EXISTS estoque_reset_historico (\n"
                . "id INT AUTO_INCREMENT PRIMARY KEY,\n"
                . "data_reset DATETIME NOT NULL,\n"
                . "total_saida INT NOT NULL DEFAULT 0,\n"
                . "total_estoque INT NOT NULL DEFAULT 0\n"
                . ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        }
        else
        {
            $comando_sql = "CREATE TABLE IF NOT EXISTS estoque (\n"
                . "id INTEGER PRIMARY KEY AUTOINCREMENT,\n"
                . "nome_item VARCHAR(255) NOT NULL UNIQUE,\n"
                . "ultima_vez_adicionado DATETIME NOT NULL,\n"
                . "stock INTEGER NOT NULL DEFAULT 0,\n"
                . "total_saida INTEGER NOT NULL DEFAULT 0\n"
                . ")";

            $comando_sql_historico = "CREATE TABLE IF NOT EXISTS estoque_reset_historico (\n"
                . "id INTEGER PRIMARY KEY AUTOINCREMENT,\n"
                . "data_reset DATETIME NOT NULL,\n"
                . "total_saida INTEGER NOT NULL DEFAULT 0,\n"
                . "total_estoque INTEGER NOT NULL DEFAULT 0\n"
                . ")";
        }

        $conexao->exec($comando_sql);
        $conexao->exec($comando_sql_historico);
        
        if ($driver === 'mysql')
        {
            $colunas = $conexao->query("SHOW COLUMNS FROM estoque")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('total_saida', $colunas))
            {
                $conexao->exec("ALTER TABLE estoque ADD COLUMN total_saida INT NOT NULL DEFAULT 0");
            }
        }
        else if ($driver === 'sqlite')
        {
            $colunas = $conexao->query("PRAGMA table_info(estoque)")->fetchAll(PDO::FETCH_ASSOC);
            $nomes_colunas = array_column($colunas, 'name');
            if (!in_array('total_saida', $nomes_colunas))
            {
                $conexao->exec("ALTER TABLE estoque ADD COLUMN total_saida INTEGER NOT NULL DEFAULT 0");
            }
        }
    }

    public static function onMostrarTabelaResumo($param)
    {
        $mostrarTabela = empty($param['mostrar_tabela']) ? 1 : 0;

        AdiantiCoreApplication::loadPage(__CLASS__, 'onReload', [
            'mostrar_tabela' => $mostrarTabela,
            'offset' => 0,
            'first_page' => 1,
        ]);
    }

    public function aoAdicionarItem($param)
    {
        try
        {
            $dados = $this->formulario->getData();
            $nome_item = trim((string) ($dados->nome_item ?? ''));
            $quantidade = (int) ($dados->quantidade ?? 0);

            if ($nome_item === '')
            {
                throw new Exception('Selecone um item.');
            }
            
            if ($quantidade <= 0)
            {
                throw new Exception('Informe uma quantidade válida.');
            }

            TTransaction::open('estoque');

            $repositorio = new TRepository('estoque');
            $criterio = new TCriteria;
            $criterio->add(new TFilter('nome_item', '=', $nome_item));
            $criterio->setProperty('limit', 1);

            $itens = $repositorio->load($criterio);
            $agora = date('Y-m-d H:i:s');

            if ($itens)
            {
                $item = $itens[0];
                $item->stock = ((int) $item->stock) + $quantidade;
                $item->ultima_vez_adicionado = $agora;
                $item->store();
            }
            else
            {
                $item = new estoque;
                $item->nome_item = $nome_item;
                $item->stock = $quantidade;
                $item->ultima_vez_adicionado = $agora;
                $item->store();
            }

            TTransaction::close();

            $dados->quantidade = 1;
            $this->formulario->setData($dados);
            $this->onReload(['offset' => 0, 'first_page' => 1]);

            TToast::show('success', 'Item registrado com sucesso.', 'top right', 'far:check-circle' );
        }
        catch (Exception $e)
        {
            $conexao = TTransaction::get();
            if ($conexao && $conexao->inTransaction())
            {
                TTransaction::rollback();
            }
            new TMessage('error', $e->getMessage());
        }
    }
    
    public function aoRemoverItem($param)
    {
        try
        {
            $dados = $this->formulario->getData();
            $nome_item = trim((string) ($dados->nome_item ?? ''));
            $quantidade = (int) ($dados->quantidade ?? 0);

            if ($nome_item === '')
            {
                throw new Exception('Selecione um item.');
            }
            
            if ($quantidade <= 0)
            {
                throw new Exception('Informe uma quantidade válida.');
            }

            TTransaction::open('estoque');

            $repositorio = new TRepository('estoque');
            $criterio = new TCriteria;
            $criterio->add(new TFilter('nome_item', '=', $nome_item));
            $criterio->setProperty('limit', 1);

            $itens = $repositorio->load($criterio);
            if (!$itens)
            {
                throw new Exception('Item não encontrado no estoque.');
            }
            
            $item = $itens[0];
            $estoque_atual = (int) $item->stock;
            if ($quantidade > $estoque_atual)
            {
                throw new Exception("Quantidade índisponivel. Estoque atual: {$estoque_atual}.");
            }
            
            $item->stock = $estoque_atual - $quantidade;
            $item->total_saida = ((int) ($item->total_saida ?? 0)) + $quantidade;
            $item->store();

            TTransaction::close();

            $dados->quantidade = 1;
            $this->formulario->setData($dados);
            $this->onReload(['offset' => 0, 'first_page' => 1]);

            TToast::show('success', 'Quantidade removida com sucesso.', 'top right', 'far:check-circle' );
        }
        catch (Exception $e)
        {
            $conexao = TTransaction::get();
            if ($conexao && $conexao->inTransaction())
            {
                TTransaction::rollback();
            }
            new TMessage('error', $e->getMessage());
        }
    }

    public function confirmarReset($param)
    {
    $action_sim = new TAction([$this, 'aoResetarSaida']);
    
    new TQuestion('Você tem certeza que deseja zerar as estatísticas de saída?', $action_sim);
    }
    
    public function aoResetarSaida($param)
    {
        try
        {
            TTransaction::open('estoque');

            $conexao = TTransaction::get();
            $resumo = $conexao->query('SELECT COALESCE(SUM(total_saida), 0) AS total_saida, COALESCE(SUM(stock), 0) AS total_estoque FROM estoque')->fetch(PDO::FETCH_ASSOC);
            $total_saida = (int) ($resumo['total_saida'] ?? 0);
            $total_estoque = (int) ($resumo['total_estoque'] ?? 0);
            $data_reset = date('Y-m-d H:i:s');

            $conexao->exec("INSERT INTO estoque_reset_historico (data_reset, total_saida, total_estoque) VALUES ('{$data_reset}', {$total_saida}, {$total_estoque})");
            $conexao->exec('UPDATE estoque SET total_saida = 0');

            TTransaction::close();
            $this->onReload(['offset' => 0, 'first_page' => 1, 'mostrar_tabela' => 1]);

        TToast::show('success', 'Gráfico de saída resetado com sucesso.', 'top right', 'far:check-circle' );
        }
        catch (Exception $e)
        {
            $conexao = TTransaction::get();
            if ($conexao && $conexao->inTransaction())
            {
                TTransaction::rollback();
            }
            new TMessage('error', $e->getMessage());
        }
    }

    public function onReload($param = null)
    {
        try
        {
            TTransaction::open('estoque');
            $conexao = TTransaction::get();

            $repositorio = new TRepository('estoque');
            $limite = 20;

            $criterio = new TCriteria;
            $criterio->setProperties((array) $param);
            $criterio->setProperty('order', 'id');
            $criterio->setProperty('direction', 'asc');
            $criterio->setProperty('limit', $limite);

            $objetos = $repositorio->load($criterio, FALSE);
            
            $itens_grafico = $repositorio->load(new TCriteria, FALSE);
            $historico_reset = $conexao->query('SELECT id, data_reset, total_saida, total_estoque FROM estoque_reset_historico ORDER BY data_reset DESC')->fetchAll(PDO::FETCH_ASSOC);
            $total_itens_estoque = 0;
            $total_itens_saida = 0;
            $total_itens_zerados = 0;
            $total_itens_baixos = 0;
            if ($itens_grafico)
            {
                foreach ($itens_grafico as $item_grafico)
                {
                    $estoque_item = (int) ($item_grafico->stock ?? 0);

                    $total_itens_estoque += $estoque_item;
                    $total_itens_saida += (int) ($item_grafico->total_saida ?? 0);

                    if ($estoque_item === 0)
                    {
                        $total_itens_zerados++;
                    }
                    elseif ($estoque_item >= 1 && $estoque_item <= 3)
                    {
                        $total_itens_baixos++;
                    }
                }
            }

            $mostrar_tabela = isset($param['mostrar_tabela']) && (int) $param['mostrar_tabela'] === 1;

            $this->indicador1->setValue($total_itens_estoque);
            $this->indicador2->setValue($total_itens_saida);
            $this->indicador3->setValue($total_itens_zerados);
            $this->indicador4->setValue($total_itens_baixos);
            $this->renderizarGraficosPizza($itens_grafico, $historico_reset, $mostrar_tabela);

            $this->gradeDados->clear();
            if ($objetos)
            {
                foreach ($objetos as $objeto)
                {
                    $this->gradeDados->addItem($objeto);
                }
            }

            $criterio_contagem = clone $criterio;
            $criterio_contagem->resetProperties();
            $total_registros = $repositorio->count($criterio_contagem);

            $this->navegacaoPagina->setCount($total_registros);
            $this->navegacaoPagina->setProperties((array) $param);
            $this->navegacaoPagina->setLimit($limite);

            TTransaction::close();
            $this->carregado = true;
        }
        catch (Exception $e)
        {
            $conexao = TTransaction::get();
            if ($conexao && $conexao->inTransaction())
            {
                TTransaction::rollback();
            }
            new TMessage('error', $e->getMessage());
        }
    }

    public function show()
    {
        if (!$this->carregado)
        {
            $this->onReload(func_get_arg(0));
        }

        parent::show();
    }
}
