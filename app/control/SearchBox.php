<?php
/**
 * SearchBox
 *
 * @version    8.4
 * @package    control
 * @author     Pablo Dall'Oglio
 * @copyright  Copyright (c) 2006 Adianti Solutions Ltd. (http://www.adianti.com.br)
 * @license    https://adiantiframework.com.br/license-template
 */
class SearchBox extends TPage
{
    private $form;
    
    /**
     * Constructor method
     */
    public function __construct()
    {
        parent::__construct('search_box');
        
        $this->form = new TForm('search_box');
        
        $entrada = new TMultiSearch('input');
        $entrada->setSize('calc(100% - 20px)',28);
        $entrada->addItems( $this->obterProgramas() );
        $entrada->setMinLength(1);
        $entrada->setMaxSize(1);
        $entrada->setOption('dropdownParent', '#sidebar');
        $entrada->setChangeAction(new TAction(array('SearchBox', 'carregarPrograma')));
        
        $this->form->add($entrada);
        $this->form->setFields(array($entrada));
        parent::add($this->form);
    }
    
    /**
     * Returns an indexed array with all programs
     */
    public function obterProgramas()
    {
        try
        {
            TTransaction::open('permission');
            $usuario = SystemUser::newFromLogin( TSession::getValue('login') );
            $programas = $usuario->getProgramsList();
            
            $menu = new TMenuParser('menu.xml');
            $programas_menu = $menu->getIndexedPrograms();
            
            foreach ($programas as $programa => $rotulo)
            {
                if (!isset($programas_menu[$programa]))
                {
                    unset($programas[$programa]);
                }
            }
            
            TTransaction::close();
            return $programas;
        }
        catch (Exception $e)
        {
            new TMessage('error', $e->getMessage());
        }
    }
    
    /**
     * Load an specific program
     */
    public static function carregarPrograma($param)
    {
        if (isset($param['input']))
        {
            $programa = $param['input'][0];
            if ($programa)
            {
                TApplication::loadPage($programa);
                TScript::create('Template.findQueryStringMenuItem(true)', true, 300);
            }
        }
    }
}
