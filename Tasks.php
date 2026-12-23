<?php

namespace Piwik\Plugins\InternetData;

class Tasks extends \Piwik\Plugin\Tasks
{
    public function schedule()
    {
        $this->daily('purgeAnswers');
    }

    public function purgeAnswers()
    {
        Answers::purge();
    }
}
