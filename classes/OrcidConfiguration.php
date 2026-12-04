<?php

namespace APP\plugins\generic\deiaSurvey\classes;

use PKP\db\DAORegistry;

class OrcidConfiguration
{
    private const ORCID_PLUGIN_NAME = 'orcidprofileplugin';

    public function getOrcidConfiguration(int $contextId): ?array
    {
        $orcidProfileConfiguration = $this->getPluginOrcidConfiguration($contextId, self::ORCID_PLUGIN_NAME, ['orcidProfileAPIPath', 'orcidClientId', 'orcidClientSecret']);
        if (!is_null($orcidProfileConfiguration)) {
            return $orcidProfileConfiguration;
        }

        return null;
    }

    private function getPluginOrcidConfiguration($contextId, $pluginName, $settingsNames): ?array
    {
        $pluginSettingsDao = DAORegistry::getDAO('PluginSettingsDAO');

        if (!$pluginSettingsDao->getSetting($contextId, $pluginName, 'enabled')) {
            return null;
        }

        $apiPath = $pluginSettingsDao->getSetting($contextId, $pluginName, $settingsNames[0]);
        if (!is_null($apiPath)) {
            $clientId = $pluginSettingsDao->getSetting($contextId, $pluginName, $settingsNames[1]);
            $clientSecret = $pluginSettingsDao->getSetting($contextId, $pluginName, $settingsNames[2]);

            return [
                'pluginName' => $pluginName,
                'apiPath' => $apiPath,
                'clientId' => $clientId,
                'clientSecret' => $clientSecret
            ];
        }

        return null;
    }
}
