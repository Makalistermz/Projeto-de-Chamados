<?php
use Adianti\Control\TPage;
use Adianti\Widget\Container\TVBox;
use Adianti\Widget\Container\TPanelGroup;
use Adianti\Widget\Util\TFullCalendar;
use Adianti\Database\TTransaction;
use Adianti\Database\TRepository;
use Adianti\Database\TCriteria;
use Adianti\Widget\Base\TElement;
    
class calendar extends TPage
{
    public function __construct()
    {
        parent::__construct();
    
        $container = new TVBox;
        $container->id = 'calendar_premium_container';
        $container->style = 'width: 100%; padding: 20px;';

        $css_file = 'app/resources/calendar.css';
        $css_content = file_get_contents($css_file);
        $style = new TElement('style');
        $style->add($css_content);
    
        $calendario = new TFullCalendar(date('Y-m-d'), 'month');
        $calendario->setHeight(760);
        $calendario->setOption('locale', 'pt-br');
    
        $tipo_icones = [
            'manutencao_preventiva' => '🔧',
            'manutencao_corretiva'  => '🛠️',
            'vencimento_contrato'   => '📄',
            'vencimento_licenca'    => '🔑',
            'manutencao_agendada'   => '⚙️',
            'atividade_geral'       => '📍',
            'inspecao'              => '🔍',
            'outro'                 => '📌',
        ];
    
        try {
            TTransaction::open('default');
    
            $repository = new TRepository('CalendarEvent');
            $criteria   = new TCriteria;
            $criteria->setProperty('order', 'data_inicio');
    
            $eventos = $repository->load($criteria, false);
    
            if ($eventos) {
                foreach ($eventos as $evento) {
                    $icone  = $tipo_icones[$evento->tipo] ?? '📌';
                    $titulo = $icone . ' ' . $evento->titulo;
                    $cor    = $evento->cor ?: '#1d70b8';
    
                    $data_inicio = $evento->data_inicio;
                    $data_fim    = $evento->data_fim ?: $evento->data_inicio;
    
                    $tooltip = $evento->titulo;
                    if (!empty($evento->responsavel)) {
                        $tooltip .= ' | Resp: ' . $evento->responsavel;
                    }
    
                    $calendario->addEvent(
                        $evento->id,
                        $titulo,
                        $data_inicio,
                        $data_fim,
                        $tooltip,
                        $cor
                    );
                }
            }
     
            TTransaction::close();
    
        } catch (Exception $e) {
            $hoje = date('Y-m-d');
            $calendario->addEvent(1, '🔧 Revisão Preventiva',    date('Y-m-d', strtotime('+2 day')),  date('Y-m-d', strtotime('+2 day')),  null, '#1d70b8');
            $calendario->addEvent(2, '📄 Vencimento de Contrato', date('Y-m-d', strtotime('+5 day')),  date('Y-m-d', strtotime('+5 day')),  null, '#c0392b');
            $calendario->addEvent(3, '⚙️ Manutenção Agendada',   date('Y-m-d', strtotime('+9 day')),  date('Y-m-d', strtotime('+9 day')),  null, '#16a085');
            $calendario->addEvent(4, '📍 Atividade de Hoje',      $hoje,                               $hoje,                               null, '#f39c12');
    
            TTransaction::rollback();
        }

        $css_file = 'app/resources/calendar.css';
        if (file_exists($css_file)) {
            $css_content = file_get_contents($css_file);
            $style = new TElement('style');
            $style->add($css_content);
            $container->add($style);
}
    
        $container->add($calendario);
        parent::add($container);
    }
}
?>