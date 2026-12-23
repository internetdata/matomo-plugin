<?php

namespace Piwik\Plugins\InternetData;

/** A lookup that failed, and why: unreachable, quota, key or refused. */
class Failure extends \Exception
{
    /** @var string */
    public $kind;

    public function __construct(string $kind, string $message)
    {
        parent::__construct($message);
        $this->kind = $kind;
    }
}
