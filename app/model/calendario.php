<?php

    use Adianti\Database\TRecord;

    class chamados extends TRecord
    {
        const TABLENAME = 'calendario_manutencao';
        const PRIMARYKEY = 'id';
        const IDPOLICY = 'max';
    }
?>