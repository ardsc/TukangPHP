<?php

// Exception sing nggawa status HTTP. Pesene dianggep pancen ditulis kanggo
// klien, mula tetep katon senajan mode production — bedo karo exception liyane.

class HttpException extends RuntimeException
{
    public $status;

    public function __construct($status, $message = null, $previous = null)
    {
        $this->status = (int) $status;

        if (null === $message) $message = Response::statusText($status);

        parent::__construct($message, 0, $previous);
    }
}
