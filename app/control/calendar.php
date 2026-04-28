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

        $estilos = new TElement('style');
        $estilos->add()

        $container = new TVBox;
        $container->style = 'width: 100%';
        $container->class = 'system-calendar';

        $panel = new TPanelGroup('Calendário');
        $panel->class = 'system-calendar-panel';

        $intro = new TElement('div');
        $intro->class = 'system-calendar-intro';
        $intro->add('Visão mensal de manutenções e vencimentos.');
        $panel->add($intro);

        $calendar = new TFullCalendar(date('Y-m-d'), 'month');
        $calendar->setHeight(760);
        $calendar->setOption('locale', 'pt-br');

        $hoje = date('Y-m-d');
        $calendar->addEvent(1, 'Revisão preventiva', date('Y-m-d', strtotime('+2 day')), date('Y-m-d', strtotime('+2 day')), null, '#1d70b8');
        $calendar->addEvent(2, 'Vencimento de contrato', date('Y-m-d', strtotime('+5 day')), date('Y-m-d', strtotime('+5 day')), null, '#c0392b');
        $calendar->addEvent(3, 'Manutenção agendada', date('Y-m-d', strtotime('+9 day')), date('Y-m-d', strtotime('+9 day')), null, '#16a085');
        $calendar->addEvent(4, 'Atividade de hoje', $hoje, $hoje, null, '#f39c12');

        $panel->add($calendar);

        $container->add($panel);
        parent::add($container);
    }
}

?>
