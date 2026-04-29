<?php
use Adianti\Control\TPage;
use Adianti\Control\TAction;
use Adianti\Widget\Container\TVBox; 
use Adianti\Widget\Util\TXMLBreadCrumb;
use Adianti\Widget\Form\TForm;
use Adianti\Widget\Form\TFieldList;
use Adianti\Widget\Form\TEntry;
use Adianti\Widget\Form\TCombo;
use Adianti\Widget\Form\TDate;
use Adianti\Widget\Form\THidden;
use Adianti\Wrapper\BootstrapFormBuilder;
use Adianti\Widget\Dialog\TMessage;
use Adianti\Widget\Window\TWindow;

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
    
    
    public function __construct()
    {
        parent::__construct();
 
        $this->form = new BootstrapFormBuilder('my_form');
        $this->form->setFormTitle('Adicionar Manutenção ou Vencimento');
        
        $uniq = new THidden('uniq[]');
        
        $adicionar = new TCombo('adicionar[]');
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
        $this->fieldlist->addField( '<b>Unniq</b>',  $uniq,   ['width' => '0%', 'uniqid' => true] );
        $this->fieldlist->addField( '<b>Adicionar</b>',  $adicionar,  ['width' => '33%'] );
        $this->fieldlist->addField( '<b>Observação</b>',   $observacoes,   ['width' => '34%'] );
        $this->fieldlist->addField( '<b>Data</b>',   $date,   ['width' => '33%'] );
        
        $this->fieldlist->enableSorting();
        
        $this->form->addField($adicionar);
        $this->form->addField($observacoes);
        $this->form->addField($date);
        
        $this->fieldlist->addHeader();
        $this->fieldlist->addDetail( new stdClass );
        $this->fieldlist->addDetail( new stdClass );
        $this->fieldlist->addDetail( new stdClass );
        $this->fieldlist->addDetail( new stdClass );
        $this->fieldlist->addDetail( new stdClass );
        $this->fieldlist->addCloneAction();
        
        $this->form->addContent( [$this->fieldlist] );
        
        $this->form->addAction( 'Salvar', new TAction([$this, 'onSave']), 'fa:save blue');
        $this->form->addAction( 'Limpar', new TAction([$this, 'onClear']), 'fa:eraser red');
        
        $vbox = new TVBox;
        $vbox->style = 'width: 100%';
        $vbox->add(new TXMLBreadCrumb('menu.xml', __CLASS__));
        $vbox->add($this->form);
        
        parent::add($vbox);
    }
    
    public static function showRow($param)
    {
        new TMessage('info', str_replace('","', '",<br>&nbsp;"', json_encode($param)));
    }
    
    public static function onClear($param)
    {
        TFieldList::clear('my_field_list');
        TFieldList::addRows('my_field_list', 4);
    }
    
    public static function onFill($param)
    {
        $data = new stdClass;
        $data->adicionar  = [ 1,2,3,4,5,6,7,8 ];
        $data->observacoes   = [ 'Part. One', 'Part. Two', 'Part. Three', 'Part. Four', 'Part. Five', 'Part. Six', 'Part. Seven', 'Part. Eight' ];
        $data->number = [ '10,10','20,20', '30,30', '40,40', '50,50' ];
        $data->date   = [ date('Y-m-d'),
                            date('Y-m-d', strtotime("+1 days")),
                            date('Y-m-d', strtotime("+2 days")),
                            date('Y-m-d', strtotime("+3 days")),
                            date('Y-m-d', strtotime("+4 days")) ];
        TForm::sendData('my_form', $data);
    }
    
    public static function onClearFill($param)
    {
    
        TFieldList::clear('my_field_list');
        TFieldList::addRows('my_field_list', 4, 100);
        
        $data = new stdClass;
        $data->adicionar  = [ 1,2,3,4,5,6,7,8 ];
        $data->observacoes   = [ 'Part. One', 'Part. Two', 'Part. Three', 'Part. Four', 'Part. Five', 'Part. Six', 'Part. Seven', 'Part. Eight' ];
        $data->number = [ '10,10','20,20', '30,30', '40,40', '50,50' ];
        $data->date   = [ date('Y-m-d'),
                            date('Y-m-d', strtotime("+1 days")),
                            date('Y-m-d', strtotime("+2 days")),
                            date('Y-m-d', strtotime("+3 days")),
                            date('Y-m-d', strtotime("+4 days")) ];
        
        TForm::sendData('my_form', $data, false, true, 400);
    }
    
    public static function onSave($param)
    {
        $win = TWindow::create('test', 0.6, 0.8);
        $win->add( '<pre>'.str_replace("\n", '<br>', print_r($param, true) ).'</pre>'  );
        $win->show();
    }
}
