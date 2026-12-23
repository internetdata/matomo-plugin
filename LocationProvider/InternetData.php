<?php

namespace Piwik\Plugins\InternetData\LocationProvider;

use Piwik\Common;
use Piwik\Piwik;
use Piwik\Plugins\InternetData\Failure;
use Piwik\Plugins\InternetData\Lookup;
use Piwik\Plugins\UserCountry\LocationProvider;
use Piwik\SettingsServer;

/** Where visitors are, for Matomo's own location reports: Administration > System > Geolocation. */
class InternetData extends LocationProvider
{
    const ID = 'internetdata';
    const TITLE = 'InternetData';

    /** An address every source of ours has a country for. */
    const KNOWN_IP = '8.8.8.8';

    /** Matomo's name for each part of a location, and ours. */
    const FIELDS = [
        self::COUNTRY_CODE_KEY => 'country',
        self::REGION_CODE_KEY => 'region_code',
        self::REGION_NAME_KEY => 'region',
        self::CITY_NAME_KEY => 'city',
        self::POSTAL_CODE_KEY => 'postal_code',
        self::LATITUDE_KEY => 'latitude',
        self::LONGITUDE_KEY => 'longitude',
        self::ISP_KEY => 'as_name',
        self::ORG_KEY => 'company',
    ];

    public function getLocation($info)
    {
        try {
            $record = Lookup::getInstance()->ask($info['ip']);
        } catch (Failure $e) {
            if (Common::isPhpCliMode() && !SettingsServer::isTrackerApiRequest()) {
                // `usercountry:attribute`, which would write Matomo's own guess over the country a visit has.
                throw new \Exception(Piwik::translate('InternetData_LookupFailed', $e->getMessage()));
            }
            return false;
        }
        if ($record === null || $record->get('country') === '') {
            return false;
        }
        $location = [];
        foreach (self::FIELDS as $key => $field) {
            if ($record->get($field) !== '') {
                $location[$key] = $record->get($field);
            }
        }
        $this->completeLocationResult($location);
        return $location;
    }

    public function isAvailable()
    {
        return Lookup::getInstance()->isSetUp();
    }

    public function isWorking()
    {
        try {
            $record = Lookup::getInstance()->ask(self::KNOWN_IP);
        } catch (Failure $e) {
            return Piwik::translate('InternetData_LookupFailed', $e->getMessage());
        }
        return $record !== null && $record->get('country') !== ''
            ? true
            : Piwik::translate('InternetData_NoCountry', implode(', ', Lookup::getInstance()->databases()));
    }

    public function getSupportedLocationInfo()
    {
        $supported = [
            self::CONTINENT_CODE_KEY => true, self::CONTINENT_NAME_KEY => true,
            self::COUNTRY_CODE_KEY => true, self::COUNTRY_NAME_KEY => true,
        ];
        try {
            $record = Lookup::getInstance()->ask(self::KNOWN_IP);
        } catch (Failure $e) {
            $record = null;
        }
        // What your plan or your databases answer beyond that shows on an address they know all of.
        foreach (self::FIELDS as $key => $field) {
            if ($record !== null && $record->get($field) !== '') {
                $supported[$key] = true;
            }
        }
        return $supported;
    }

    public function getInfo()
    {
        return [
            'id' => self::ID,
            'title' => self::TITLE,
            'description' => Piwik::translate('InternetData_ProviderDescription'),
            'install_docs' => Piwik::translate('InternetData_ProviderInstall', [
                '<a href="https://app.internetdata.io" target="_blank" rel="noreferrer noopener">', '</a>',
            ]),
            'order' => 5,
        ];
    }
}
