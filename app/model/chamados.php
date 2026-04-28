<?php

    use Adianti\Database\TRecord;

    class chamados extends TRecord
    {
        const TABLENAME = 'chamados';
        const PRIMARYKEY = 'id';
        const IDPOLICY = 'max';
    }
?>