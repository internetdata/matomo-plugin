<?php

namespace Piwik\Plugins\InternetData;

use Piwik\Plugin;

class InternetData extends Plugin
{
    /** Loaded while visits are tracked, which is when each is looked up. */
    public function isTrackerPlugin()
    {
        return true;
    }
}
