<?php

use Adianti\Database\TRecord;

class estoque extends TRecord
{
    const TABLENAME  = 'estoque';
    const PRIMARYKEY = 'id';
    const IDPOLICY   = 'max';
}
