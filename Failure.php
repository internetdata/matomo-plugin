<?php

namespace Piwik\Plugins\InternetData;

/** A lookup that failed, and why. */
class Failure extends \Exception
{
    /** @var int how long the API asks to be left alone, in seconds, or 0 */
    public $retryAfter;

    public function __construct(string $message, int $retryAfter = 0)
    {
        parent::__construct($message);
        $this->retryAfter = $retryAfter;
    }
}
