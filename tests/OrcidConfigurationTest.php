<?php

namespace APP\plugins\generic\deiaSurvey\tests;

require_once(dirname(__DIR__, 1) . '/autoload.php');

use APP\plugins\generic\deiaSurvey\classes\OrcidConfiguration;

import('lib.pkp.tests.PKPTestCase');

class OrcidConfigurationTest extends \PKPTestCase
{
    private $orcidConfiguration;
    private $contextId = 10;
    private $orcidAPIPath = 'https://pub.sandbox.orcid.org/';
    private $orcidClientId = 'APP-F1RSTCL1ENT1ID';
    private $orcidClientSecret = 'first-false-secret-33ba178dc2b9';
    private $deiaAPIPath = 'https://api.sandbox.orcid.org/';

    protected function setUp(): void
    {
        $this->orcidConfiguration = new OrcidConfiguration();
        parent::setUp();
    }

    protected function tearDown(): void
    {
        $pluginSettingsToClean = [
            'deiasurveyplugin' => ['orcidAPIPath', 'orcidClientId', 'orcidClientSecret'],
            'orcidprofileplugin' => ['enabled', 'orcidProfileAPIPath', 'orcidClientId', 'orcidClientSecret']
        ];
        $pluginSettingsDao = \DAORegistry::getDAO('PluginSettingsDAO');

        foreach ($pluginSettingsToClean as $pluginName => $settings) {
            foreach ($settings as $settingName) {
                $pluginSettingsDao->deleteSetting($this->contextId, $pluginName, $settingName);
            }
        }

        parent::tearDown();
    }

    private function insertPluginSettings($pluginName, $settingName, $settingValue)
    {
        $pluginSettingsDao = \DAORegistry::getDAO('PluginSettingsDAO');
        $pluginSettingsDao->updateSetting($this->contextId, $pluginName, $settingName, $settingValue);
    }

    public function testNoOrcidConfiguration(): void
    {
        $orcidConfiguration = $this->orcidConfiguration->getOrcidConfiguration($this->contextId);
        $this->assertNull($orcidConfiguration);
    }

    public function testOrcidConfigurationFromOrcidPlugin(): void
    {
        $this->insertPluginSettings('orcidprofileplugin', 'enabled', true);
        $this->insertPluginSettings('orcidprofileplugin', 'orcidProfileAPIPath', $this->orcidAPIPath);
        $this->insertPluginSettings('orcidprofileplugin', 'orcidClientId', $this->orcidClientId);
        $this->insertPluginSettings('orcidprofileplugin', 'orcidClientSecret', $this->orcidClientSecret);
        $orcidConfiguration = $this->orcidConfiguration->getOrcidConfiguration($this->contextId);

        $expectedConfiguration = [
            'pluginName' => 'orcidprofileplugin',
            'apiPath' => $this->orcidAPIPath,
            'clientId' => $this->orcidClientId,
            'clientSecret' => $this->orcidClientSecret
        ];
        $this->assertEquals($expectedConfiguration, $orcidConfiguration);
    }

    public function testDisabledPluginDoesNotExposeTheOrcidConfiguration(): void
    {
        $this->insertPluginSettings('orcidprofileplugin', 'enabled', false);
        $this->insertPluginSettings('orcidprofileplugin', 'orcidProfileAPIPath', $this->orcidAPIPath);
        $this->insertPluginSettings('orcidprofileplugin', 'orcidClientId', $this->orcidClientId);
        $this->insertPluginSettings('orcidprofileplugin', 'orcidClientSecret', $this->orcidClientSecret);

        self::assertNull($this->orcidConfiguration->getOrcidConfiguration($this->contextId));
    }

    public function testIgnoresOrcidConfigurationFromDeiaPlugin(): void
    {
        $this->insertPluginSettings('deiasurveyplugin', 'orcidAPIPath', $this->deiaAPIPath);
        $this->insertPluginSettings('deiasurveyplugin', 'orcidClientId', 'APP-S3C0NDCL1ENT1D');
        $this->insertPluginSettings('deiasurveyplugin', 'orcidClientSecret', 'second-false-secret-33ba178dc2b9');
        $orcidConfiguration = $this->orcidConfiguration->getOrcidConfiguration($this->contextId);

        $this->assertNull($orcidConfiguration);
    }
}
