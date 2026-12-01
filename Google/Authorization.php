<?php

/**
 * Piwik - free/libre analytics platform
 *
 * @link http://piwik.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 *
 */

namespace Piwik\Plugins\GoogleAnalyticsImporter\Google;

use Piwik\ArchiveProcessor\PluginsArchiver;
use Piwik\Common;
use Piwik\Container\StaticContainer;
use Piwik\Log\LoggerInterface;
use Piwik\Option;
use Piwik\Piwik;
use Piwik\Plugins\GoogleAnalyticsImporter\Encryption;
use Piwik\Plugins\GoogleAnalyticsImporter\Exceptions\SecretConfigurationException;
use Piwik\SettingsPiwik;
use Piwik\Url;

class Authorization
{
    public const ACCESS_TOKEN_OPTION_NAME = 'GoogleAnalyticsImporter.oauthAccessToken';
    public const CLIENT_CONFIG_OPTION_NAME = 'GoogleAnalyticsImporter.clientConfiguration';

    /**
     * @var Encryption
     */
    private $encryption;

    public function __construct(?Encryption $encryption = null)
    {
        $this->encryption = $encryption ?: new Encryption();
    }

    public function hasAccessToken()
    {
        $value = $this->getAccessToken();
        return !empty($value);
    }
    private function getAccessToken()
    {
        $value = Option::get(self::ACCESS_TOKEN_OPTION_NAME);
        return $this->decryptOptionValue($value);
    }
    public function hasClientConfiguration()
    {
        $value = $this->getClientConfiguration();
        return !empty($value);
    }
    public function getClientConfiguration()
    {
        $value = Option::get(self::CLIENT_CONFIG_OPTION_NAME);
        $value = $this->decryptOptionValue($value);
        $value = @json_decode($value, \true);
        return $value;
    }
    /**
     * Decrypts a stored option value. Plaintext (legacy) values are returned unchanged.
     * If the value is encrypted but cannot be decrypted (e.g. the encryption key is
     * missing or was rotated), the failure is logged and an empty string is returned so
     * callers treat the credentials as "not configured" instead of failing during
     * archiving/cron.
     */
    private function decryptOptionValue($value)
    {
        if (!is_string($value) || $value === '') {
            return $value;
        }
        try {
            return $this->encryption->decryptString($value);
        } catch (SecretConfigurationException $e) {
            StaticContainer::get(LoggerInterface::class)->error(
                'GoogleAnalyticsImporter: failed to decrypt stored credentials: {message}',
                ['message' => $e->getMessage()]
            );
            return '';
        }
    }
    public function validateConfig($config)
    {
        $value = json_decode($config, \true);
        if (!is_array($value)) {
            throw new \Exception(Piwik::translate('GoogleAnalyticsImporter_InvalidClientJson'));
        }
        // the GA4 import reads only the 'web' client (config/config.php), while the sign-in flow's
        // Google\Client::setAuthConfig() prefers an 'installed' one, so only a lone web client works for both
        $client = !isset($value['installed']) && isset($value['web']) ? $value['web'] : null;
        $isUsable = is_array($client)
            && !empty($client['client_id']) && is_string($client['client_id'])
            && !empty($client['client_secret']) && is_string($client['client_secret']);
        if (!$isUsable) {
            throw new \Exception(Piwik::translate('GoogleAnalyticsImporter_MissingClientConfiguration'));
        }
    }
    public function saveConfig($config)
    {
        Option::set(self::CLIENT_CONFIG_OPTION_NAME, $this->encryption->encryptString($config));
    }
    public function saveAccessToken($oauthCode, \Matomo\Dependencies\GoogleAnalyticsImporter\Google\Client $client)
    {
        $accessToken = $client->fetchAccessTokenWithAuthCode($oauthCode);
        $tokenInfo = $this->getTokenInfo($accessToken, $client);
        // if token is not valid for offline access redirect back to get it granted
        if ($tokenInfo->access_type != 'offline') {
            Url::redirectToUrl($client->createAuthUrl());
        }
        $accessTokenStr = json_encode($accessToken);
        Option::set(self::ACCESS_TOKEN_OPTION_NAME, $this->encryption->encryptString($accessTokenStr));
    }
    /**
     * Returns information for the given access token
     *
     * @param array $accessToken
     * @return \Matomo\Dependencies\GoogleAnalyticsImporter\Google\Service\Oauth2\Tokeninfo
     * @throws \Exception
     */
    protected function getTokenInfo(
        #[\SensitiveParameter]
        $accessToken,
        $client
    ) {
        $service = new \Matomo\Dependencies\GoogleAnalyticsImporter\Google\Service\Oauth2($client);
        return $service->tokeninfo(['access_token' => $accessToken['access_token']]);
    }
    public function configureClient(\Matomo\Dependencies\GoogleAnalyticsImporter\Google\Client $client)
    {
        $clientConfig = $this->getClientConfiguration();
        try {
            @$client->setAuthConfig($clientConfig);
        } catch (\Exception $e) {
            throw new \Exception(Piwik::translate('GoogleAnalyticsImporter_MissingClientConfiguration'));
        }
        // no client config available
        if (!$client->getClientId() || !$client->getClientSecret()) {
            throw new \Exception(Piwik::translate('GoogleAnalyticsImporter_MissingClientConfiguration'));
        }
        $accessToken = $this->getAccessToken();
        if (!empty($accessToken)) {
            $client->setAccessToken($accessToken);
        }
        //since there ie no host defined when running via console it results in error, but we don't need to set any URI when running console commands so can be ignored
        $expectedUri = Url::getCurrentUrlWithoutQueryString() . '?module=GoogleAnalyticsImporter&action=processAuthCode';
        if (
            !empty($clientConfig['web']['redirect_uris']) &&
            !Common::isRunningConsoleCommand() &&
            !PluginsArchiver::isArchivingProcessActive() &&
            !$this->isMiscCron() &&
            stripos($expectedUri, 'unknown/_/console?') === false // To handle case where we are unable to determine the correct URI
        ) {
            $uri = $this->getValidUri($clientConfig['web']['redirect_uris']);
            if (empty($uri)) {
                throw new \Exception(Piwik::translate('GoogleAnalyticsImporter_InvalidRedirectUriInClientConfiguration', [self::getRedirectUriForCurrentUrl()]));
            }
            $client->setRedirectUri($uri);
        }
    }
    public function deleteClientConfiguration()
    {
        Option::delete(self::ACCESS_TOKEN_OPTION_NAME);
        Option::delete(self::CLIENT_CONFIG_OPTION_NAME);
    }
    public function getConfiguredClient()
    {
        $client = StaticContainer::get('GoogleAnalyticsImporter.googleClient');
        $this->configureClient($client);
        return $client;
    }
    protected function getUserInfoByAccessToken(\Matomo\Dependencies\GoogleAnalyticsImporter\Google\Client $client)
    {
        $service = new \Matomo\Dependencies\GoogleAnalyticsImporter\Google\Service\Oauth2($client);
        return $service->userinfo->get();
    }
    /**
     * Returns a valid ur
     *
     * @param array $uris
     * @return string|false
     */
    private function getValidUri($uris)
    {
        $validUri = Url::getCurrentUrlWithoutQueryString() . '?module=GoogleAnalyticsImporter&action=processAuthCode';
        $settingURL = SettingsPiwik::getPiwikUrl();
        if (stripos($settingURL, 'index.php') === false) {
            $settingURL .= 'index.php';
        }
        $validUriFallback = $settingURL . '?module=GoogleAnalyticsImporter&action=processAuthCode'; // Some MWP installs was not working as expected when using Url::getCurrentUrlWithoutQueryString()
        $displayedUri = self::getRedirectUriForCurrentUrl();
        foreach ($uris as $uri) {
            if (
                stripos($uri, $validUri) !== \false
                || stripos($uri, $validUriFallback) !== \false
                || stripos($uri, $displayedUri) !== \false
            ) {
                return $uri;
            }
        }
        return \false;
    }

    /**
     * The redirect URI the configuration screen asks users to register, which getValidUri() always accepts.
     */
    public static function getRedirectUriForCurrentUrl(): string
    {
        return Url::getCurrentUrlWithoutFileName() . 'index.php?module=GoogleAnalyticsImporter&action=processAuthCode';
    }

    private function isMiscCron()
    {
        $currentURL = Url::getCurrentUrlWithoutQueryString();

        return (stripos($currentURL, 'misc/cron/archive.php') !== false);
    }
}
