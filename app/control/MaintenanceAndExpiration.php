<?php
use Adianti\Control\TPage;
use Adianti\Control\TAction;
use Adianti\Widget\Container\TVBox;
use Adianti\Widget\Util\TXMLBreadCrumb;
use Adianti\Widget\Base\TScript;
use Adianti\Widget\Form\TForm;
use Adianti\Widget\Form\TFieldList;
use Adianti\Widget\Form\TEntry;
use Adianti\Widget\Form\TCombo;
use Adianti\Widget\Form\TDate;
use Adianti\Widget\Form\THidden;
use Adianti\Wrapper\BootstrapFormBuilder;
use Adianti\Widget\Dialog\TMessage;
use Adianti\Widget\Datagrid\TDataGrid;
use Adianti\Widget\Datagrid\TDataGridColumn;
use Adianti\Widget\Datagrid\TDataGridAction;
use Adianti\Widget\Datagrid\TPageNavigation;
use Adianti\Widget\Container\TPanelGroup;
use Adianti\Database\TTransaction;

class MaintenanceAndExpiration extends TPage
{
    private const ITENS_PREDEFINIDOS = [
        'Manutenção Preventiva',
        'Manutenção Corretiva',
        'Vencimento de Contrato',
        'Vencimento de Licença',
        'Manutenção Agendada',
        'Atividade Geral',
        'Inspeção',
        'Outro'
    ];

    private $form;
    private $fieldlist;
    private $datagrid;
    private $panel;

    public function __construct()
    {
        parent::__construct();

        $this->form = new BootstrapFormBuilder('my_form');
        $this->form->setFormTitle('Adicionar Manutenção ou Vencimento');

        $uniq        = new THidden('uniq[]');
        $adicionar   = new TCombo('adicionar[]');
        $adicionar->enableSearch();
        $adicionar->addItems(array_combine(self::ITENS_PREDEFINIDOS, self::ITENS_PREDEFINIDOS));
        $adicionar->setSize('100%');

        $observacoes = new TEntry('observacoes[]');
        $observacoes->setSize('100%');

        $date = new TDate('date[]');
        $date->setSize('100%');

        $this->fieldlist = new TFieldList;
        $this->fieldlist->generateAria();
        $this->fieldlist->width = '100%';
        $this->fieldlist->name  = 'my_field_list';
        $this->fieldlist->addField('<b>Uniq</b>',       $uniq,        ['width' => '0%',  'uniqid' => true]);
        $this->fieldlist->addField('<b>Tipo</b>',       $adicionar,   ['width' => '33%']);
        $this->fieldlist->addField('<b>Observação</b>', $observacoes, ['width' => '34%']);
        $this->fieldlist->addField('<b>Data</b>',       $date,        ['width' => '33%']);
        $this->fieldlist->enableSorting();

        $this->form->addField($adicionar);
        $this->form->addField($observacoes);
        $this->form->addField($date);

        $this->fieldlist->addHeader();
        $this->fieldlist->addDetail(new stdClass);
        $this->fieldlist->addDetail(new stdClass);
        $this->fieldlist->addDetail(new stdClass);
        $this->fieldlist->addDetail(new stdClass);
        $this->fieldlist->addDetail(new stdClass);
        $this->fieldlist->addCloneAction();

        $this->form->addContent([$this->fieldlist]);
        $this->form->addAction('Salvar', new TAction([$this, 'onSave']),  'fa:save blue');
        $this->form->addAction('Limpar', new TAction([$this, 'onClear']), 'fa:eraser red');

        $this->datagrid = new TDataGrid;
        $this->datagrid->style = 'width: 100%';

        $col_id   = new TDataGridColumn('id',          '#',           'center', '8%');
        $col_tipo = new TDataGridColumn('adicionar',   'Tipo',        'left',   '30%');
        $col_obs  = new TDataGridColumn('observacoes', 'Observação',  'left',   '37%');
        $col_data = new TDataGridColumn('data',        'Data',        'center', '15%');

        $col_data->setTransformer(function($value) {
            if (empty($value)) return '—';
            return date('d/m/Y', strtotime($value));
        });

        $this->datagrid->addColumn($col_id);
        $this->datagrid->addColumn($col_tipo);
        $this->datagrid->addColumn($col_obs);
        $this->datagrid->addColumn($col_data);

        $this->datagrid->createModel();

        $this->panel = new TPanelGroup('Registros Salvos');
        $this->panel->add($this->datagrid);
        $this->panel->id  = 'datagrid_panel';
        $this->panel->style = 'width: 100%; margin-top: 20px;';

        $vbox = new TVBox;
        $vbox->style = 'width: 100%';
        $vbox->add(new TXMLBreadCrumb('menu.xml', __CLASS__));
        $vbox->add($this->form);
        $vbox->add($this->panel);

        parent::add($vbox);

        $this->onLoad([]);
    }

    public static function onSave($param)
    {
        try {
            TTransaction::open('calendario_manutencao');

            $adicionars = $param['adicionar']   ?? [];
            $observs    = $param['observacoes'] ?? [];
            $dates      = $param['date']        ?? [];
            $total      = count($adicionars);

            if ($total === 0) {
                throw new Exception('Nenhum item para salvar.');
            }

            $conn = TTransaction::get();

            for ($i = 0; $i < $total; $i++) {
                $tipo = trim($adicionars[$i] ?? '');
                if (empty($tipo)) {
                    continue;
                }

                $dataFormatada = !empty($dates[$i])
                    ? date('Y-m-d', strtotime(str_replace('/', '-', $dates[$i])))
                    : null;

                $stmt = $conn->prepare("
                    INSERT INTO manutencoes (adicionar, observacoes, data)
                    VALUES (:adicionar, :observacoes, :data)
                ");

                $stmt->execute([
                    ':adicionar'   => $tipo,
                    ':observacoes' => trim($observs[$i] ?? ''),
                    ':data'        => $dataFormatada,
                ]);
            }

            TTransaction::close();

            new TMessage('info', 'Registros salvos com sucesso!');

            self::onLoad([]);

        } catch (Exception $e) {
            TTransaction::rollback();
            new TMessage('error', 'Erro ao salvar: ' . $e->getMessage());
        }
    }

    public static function onLoad($param)
    {
        try {
            TTransaction::open('calendario_manutencao');

            $conn = TTransaction::get();
            $stmt = $conn->query("
            SELECT id, adicionar, observacoes, data
            FROM manutencoes
            ORDER BY id DESC
            ");
            $rows = $stmt->fetchAll(PDO::FETCH_OBJ);

            TTransaction::close();

            $datagrid = new TDataGrid;
            $datagrid->style = 'width: 100%';

            $col_id   = new TDataGridColumn('id',          '#',          'center', '8%');
            $col_tipo = new TDataGridColumn('adicionar',   'Tipo',       'left',   '30%');
            $col_obs  = new TDataGridColumn('observacoes', 'Observação', 'left',   '42%');
            $col_data = new TDataGridColumn('data',        'Data',       'center', '13%');

            $col_data->setTransformer(function($value) {
                if (empty($value)) return '—';
                return date('d/m/Y', strtotime($value));
            });
 
            $datagrid->addColumn($col_id);
            $datagrid->addColumn($col_tipo);
            $datagrid->addColumn($col_obs);
            $datagrid->addColumn($col_data);

            $action_del = new TDataGridAction(
                ['MaintenanceAndExpiration', 'onDelete'],
                ['id' => '{id}']
            );
            $action_del->setLabel('Excluir');
            $action_del->setImage('fa:trash red');

            $datagrid->addAction($action_del);

            $datagrid->createModel();

            if ($rows) {
                foreach ($rows as $row) {
                    $datagrid->addItem($row);
                }
            }

            ob_start();
            $datagrid->show();
            $html = ob_get_clean();

            $html = str_replace(["\\", "'", "\n", "\r"], ["\\\\", "\\'", '', ''], $html);

            TScript::create("$('#datagrid_panel .panel-body').html('{$html}')");

        } catch (Exception $e) {
            TTransaction::rollback();
            new TMessage('error', 'Erro ao carregar registros: ' . $e->getMessage());
        }
    }

    public static function onDelete($param)
    {
        try {
            $id = (int) ($param['id'] ?? 0);

            if ($id <= 0) {
                throw new Exception('ID inválido.');
            }

            TTransaction::open('calendario_manutencao');

            $conn = TTransaction::get();
            $stmt = $conn->prepare("DELETE FROM manutencoes WHERE id = :id");
            $stmt->execute([':id' => $id]);

            TTransaction::close();

            new TMessage('info', 'Registro excluído com sucesso!');

            self::onLoad([]);

        } catch (Exception $e) {
            TTransaction::rollback();
            new TMessage('error', 'Erro ao excluir: ' . $e->getMessage());
        }
    }

    public static function onClear($param)
    {
        TFieldList::clear('my_field_list');
        TFieldList::addRows('my_field_list', 4);
    }
}