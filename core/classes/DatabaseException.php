<?php


// ----------------------------------------------------------------------------
// Exception
// ----------------------------------------------------------------------------

class DatabaseException extends RuntimeException
{
    // SQL sing gagal — mung kanggo log lan mode debug, ojo nganti metu ing
    // response mode production
    public $sql;

    public $bind;

    public function __construct($message, $sql = null, $bind = [], $previous = null)
    {
        parent::__construct($message, 0, $previous);

        $this->sql = $sql;
        $this->bind = $bind;
    }
}
