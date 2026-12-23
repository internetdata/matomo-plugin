<?php

namespace Piwik\Plugins\InternetData\Reports;

use Piwik\Piwik;
use Piwik\Plugin\Report;
use Piwik\Plugin\ViewDataTable;
use Piwik\Plugins\InternetData\Columns\ConnectionType;

/** Visitors > Locations > Connection type. */
class GetConnectionType extends Report
{
    protected function init()
    {
        $this->categoryId = 'General_Visitors';
        $this->subcategoryId = 'UserCountry_SubmenuLocations';
        $this->dimension = new ConnectionType();
        $this->name = Piwik::translate('InternetData_ConnectionType');
        $this->documentation = Piwik::translate('InternetData_ConnectionTypeDocumentation');
        $this->order = 12;
    }

    public function configureView(ViewDataTable $view)
    {
        $view->config->addTranslation('label', $this->dimension->getName());
        $view->config->show_search = false;
        $view->config->show_exclude_low_population = false;
        $view->config->show_offset_information = false;
        $view->config->show_pagination_control = false;
        $view->config->show_limit_control = false;
        $view->config->show_flatten_table = false;
    }
}
