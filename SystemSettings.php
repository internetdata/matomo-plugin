<?php

namespace Piwik\Plugins\InternetData;

use Piwik\Piwik;
use Piwik\Settings\FieldConfig;
use Piwik\Settings\Setting;

/**
 * Where the answers come from: Administration > System > General settings > InternetData, or an [InternetData] section
 * of config.ini.php, which keeps the key out of the database.
 */
class SystemSettings extends \Piwik\Settings\Plugin\SystemSettings
{
    const API = 'api';
    const DATABASES = 'databases';

    /** @var Setting */
    public $source;

    /** @var Setting */
    public $apiKey;

    /** @var Setting */
    public $databases;

    protected function init()
    {
        $this->title = 'InternetData';
        $text = FieldConfig::TYPE_STRING;
        $this->source = $this->makeSetting('source', self::API, $text, function (FieldConfig $field) {
            $field->title = Piwik::translate('InternetData_Source');
            $field->uiControl = FieldConfig::UI_CONTROL_RADIO;
            $field->availableValues = [
                self::API => Piwik::translate('InternetData_SourceApi'),
                self::DATABASES => Piwik::translate('InternetData_SourceDatabases'),
            ];
            $field->inlineHelp = Piwik::translate('InternetData_SourceHelp');
        });
        $this->apiKey = $this->makeSetting('apiKey', '', $text, function (FieldConfig $field) {
            $field->title = Piwik::translate('InternetData_ApiKey');
            $field->uiControl = FieldConfig::UI_CONTROL_PASSWORD;
            $field->condition = 'source=="' . self::API . '"';
            $field->inlineHelp = Piwik::translate('InternetData_ApiKeyHelp', [
                '<a href="https://app.internetdata.io" target="_blank" rel="noreferrer noopener">', '</a>',
            ]);
            $field->transform = function ($value) {
                return trim((string) $value);
            };
            $field->validate = function ($value) {
                // A key copied out of a document can bring a curly quote or an invisible space along.
                if (!preg_match('/^[!-~]*$/', trim((string) $value))) {
                    throw new \Exception(Piwik::translate('InternetData_ApiKeyWrong'));
                }
            };
        });
        // Outside Matomo's own folder, which a web server can hand files out of.
        $folder = '/var/lib/internetdata';
        $this->databases = $this->makeSetting('databases', $folder, $text, function (FieldConfig $field) {
            $field->title = Piwik::translate('InternetData_Folder');
            $field->uiControl = FieldConfig::UI_CONTROL_TEXT;
            $field->condition = 'source=="' . self::DATABASES . '"';
            $field->inlineHelp = Piwik::translate('InternetData_FolderHelp', [
                '<a href="https://internetdata.io/databases" target="_blank" rel="noreferrer noopener">', '</a>',
            ]);
            $field->transform = function ($value) {
                return rtrim(trim((string) $value), '/');
            };
        });
    }
}
