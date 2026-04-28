<?php
use Adianti\Control\TPage;
use Adianti\Widget\Base\TElement;
use Adianti\Widget\Container\TPanelGroup;
use Adianti\Widget\Container\TVBox;
use Adianti\Widget\Util\TFullCalendar;

class calendar extends TPage
{
    public function __construct()
    {
        parent::__construct();

        parent::include_css('app/resources/calendar_style.css');

        $container = new TVBox;
        $container->style = 'width: 100%; padding: 20px;';

        $panel = new TPanelGroup('AGENDA DE MANUTENÇÕES');
        $panel->class = 'system-calendar-panel';

        $calendario = new TFullCalendar(date('Y-m-d'), 'month');
        $calendario->setHeight(760);
        $calendario->setOption('locale', 'pt-br');

        $hoje = date('Y-m-d');
        $calendario->addEvent(1, '🔧 Revisão Preventiva', date('Y-m-d', strtotime('+2 day')), date('Y-m-d', strtotime('+2 day')), null, '#1d70b8');
        $calendario->addEvent(2, '📄 Vencimento de Contrato', date('Y-m-d', strtotime('+5 day')), date('Y-m-d', strtotime('+5 day')), null, '#c0392b');
        $calendario->addEvent(3, '⚙️ Manutenção Agendada', date('Y-m-d', strtotime('+9 day')), date('Y-m-d', strtotime('+9 day')), null, '#16a085');
        $calendario->addEvent(4, '📍 Atividade de Hoje', $hoje, $hoje, null, '#f39c12');

        $panel->add($calendario);
        $container->add($panel);
        parent::add($container);
    }
}

?>