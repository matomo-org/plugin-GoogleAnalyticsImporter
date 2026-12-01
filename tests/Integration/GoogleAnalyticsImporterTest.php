<?php

/**
 * Piwik - free/libre analytics platform
 *
 * @link http://piwik.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\GoogleAnalyticsImporter\tests\Integration;

use Piwik\ArchiveProcessor\Parameters;
use Matomo\Dependencies\GoogleAnalyticsImporter\Google\Client;
use Piwik\Config;
use Piwik\Container\StaticContainer;
use Piwik\Option;
use Piwik\Period\Factory;
use Piwik\Plugin\Manager;
use Piwik\Plugins\GoogleAnalyticsImporter\Google\Authorization;
use Piwik\Plugins\GoogleAnalyticsImporter\GoogleAnalyticsImporter;
use Piwik\Plugins\GoogleAnalyticsImporter\ImportStatus;
use Piwik\Segment;
use Piwik\SettingsPiwik;
use Piwik\Site;
use Piwik\Tests\Framework\Fixture;
use Piwik\Tests\Framework\TestCase\IntegrationTestCase;

/**
 * @group GoogleAnalyticsImporter
 * @group GoogleAnalyticsImporter_Integration
 */
class GoogleAnalyticsImporterTest extends IntegrationTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        Fixture::createWebsite('2015-01-02');
    }
    public function test_isRequestAuthorizedToArchive_doesNothingIfValueAlreadyFalse()
    {
        $plugin = $this->getPlugin();
        $isRequestAuthorizedToArchive = \false;
        $params = new Parameters(new Site(1), Factory::build('day', '2018-05-05'), new Segment('', [1]));
        $plugin->isRequestAuthorizedToArchive($isRequestAuthorizedToArchive, $params);
        $this->assertFalse($isRequestAuthorizedToArchive);
    }
    public function test_isRequestAuthorizedToArchive_doesNothingIfPeriodIsNotDay()
    {
        $plugin = $this->getPlugin();
        $isRequestAuthorizedToArchive = \true;
        $params = new Parameters(new Site(1), Factory::build('week', '2018-05-05'), new Segment('', [1]));
        $plugin->isRequestAuthorizedToArchive($isRequestAuthorizedToArchive, $params);
        $this->assertTrue($isRequestAuthorizedToArchive);
    }
    public function test_isRequestAuthorizedToArchive_doesNothingIfSiteHasNoImportedDateRange()
    {
        $plugin = $this->getPlugin();
        $isRequestAuthorizedToArchive = \true;
        $params = new Parameters(new Site(1), Factory::build('day', '2018-05-05'), new Segment('', [1]));
        $plugin->isRequestAuthorizedToArchive($isRequestAuthorizedToArchive, $params);
        $this->assertTrue($isRequestAuthorizedToArchive);
    }
    public function test_isRequestAuthorizedToArchive_doesNothingIfPeriodIsNotWithinImportedDateRange()
    {
        $plugin = $this->getPlugin();
        $isRequestAuthorizedToArchive = \true;
        $params = new Parameters(new Site(1), Factory::build('day', '2018-05-05'), new Segment('', [1]));
        $this->setImportedDateRange('2018-03-02', '2018-05-04');
        $plugin->isRequestAuthorizedToArchive($isRequestAuthorizedToArchive, $params);
        $this->assertTrue($isRequestAuthorizedToArchive);
    }
    public function test_isRequestAuthorizedToArchive_doesNothingIfThereIsLogDataWithinPeriodTimeframe()
    {
        $plugin = $this->getPlugin();
        $isRequestAuthorizedToArchive = \true;
        $params = new Parameters(new Site(1), Factory::build('day', '2018-05-05'), new Segment('', [1]));
        $this->setImportedDateRange('2018-03-02', '2018-05-10');
        $t = Fixture::getTracker($idSite = 1, '2018-05-05 12:04:05');
        $t->setUrl('http://example.com');
        Fixture::checkResponse($t->doTrackPageView('some title'));
        $plugin->isRequestAuthorizedToArchive($isRequestAuthorizedToArchive, $params);
        $this->assertTrue($isRequestAuthorizedToArchive);
    }
    public function test_isRequestAuthorizedToArchive_disablesArchivingIfPeriodIsInImportedDateRange_andNoVisitsExistForPeriod()
    {
        $plugin = $this->getPlugin();
        $isRequestAuthorizedToArchive = \true;
        $params = new Parameters(new Site(1), Factory::build('day', '2018-05-05'), new Segment('', [1]));
        $this->setImportedDateRange('2018-03-02', '2018-05-10');
        $plugin->isRequestAuthorizedToArchive($isRequestAuthorizedToArchive, $params);
        $this->assertFalse($isRequestAuthorizedToArchive);
    }
    protected static function configureFixture($fixture)
    {
        parent::configureFixture($fixture);
        $fixture->createSuperUser = \true;
    }
    /**
     * @dataProvider getRequestUrisForOAuthClientValues
     */
    public function testGetConfigureConnectPropsProvidesOAuthClientValuesForTheCurrentHost(string $requestUri)
    {
        $serverBackup = $_SERVER;
        $getBackup = $_GET;
        $generalConfig = Config::getInstance()->General;
        $generalBackup = $generalConfig;
        $generalConfig['trusted_hosts'] = ['analytics.example.com'];
        $generalConfig['disable_tracking_matomo_app_links'] = 0;
        Config::getInstance()->General = $generalConfig;
        $_SERVER['HTTP_HOST'] = 'analytics.example.com';
        $_SERVER['HTTPS'] = 'on';
        $_SERVER['REQUEST_URI'] = $requestUri;
        $_GET['module'] = 'GoogleAnalyticsImporter';
        $_GET['action'] = 'index';
        $_SERVER['SCRIPT_NAME'] = '/matomo/index.php';
        // a different host, so only the displayed URI itself can satisfy the redirect URI check
        Option::set(SettingsPiwik::OPTION_PIWIK_URL, 'https://other.example.org/');

        try {
            $props = GoogleAnalyticsImporter::getConfigureConnectProps('nonce');

            $authorization = StaticContainer::get(Authorization::class);
            $authorization->saveConfig(json_encode(['web' => [
                'client_id' => 'id',
                'client_secret' => 'secret',
                'redirect_uris' => [$props['authorizedRedirectUrl']],
            ]]));
            $client = new Client();
            $authorization->configureClient($client);
        } finally {
            $_SERVER = $serverBackup;
            $_GET = $getBackup;
            Config::getInstance()->General = $generalBackup;
        }

        $this->assertSame($props['authorizedRedirectUrl'], $client->getRedirectUri());
        $this->assertSame('https://analytics.example.com', $props['authorizedJsOrigin']);
        $this->assertSame('https://analytics.example.com/matomo/index.php?module=GoogleAnalyticsImporter&action=processAuthCode', $props['authorizedRedirectUrl']);
        $this->assertStringStartsWith('https://matomo.org/faq/general/set-up-google-analytics-import/?', $props['faqUrl']);
        $this->assertStringEndsWith('#create-the-google-oauth-client-config', $props['faqUrl']);
    }

    public static function getRequestUrisForOAuthClientValues(): array
    {
        return [
            'with index.php' => ['/matomo/index.php?module=GoogleAnalyticsImporter&action=index'],
            'without index.php' => ['/matomo/?module=GoogleAnalyticsImporter&action=index'],
        ];
    }

    /**
     * @return GoogleAnalyticsImporter
     */
    private function getPlugin()
    {
        return Manager::getInstance()->getLoadedPlugin('GoogleAnalyticsImporter');
    }
    private function setImportedDateRange(string $startDate, string $endDate)
    {
        $optionName = ImportStatus::IMPORTED_DATE_RANGE_PREFIX . 1;
        Option::set($optionName, $startDate . ',' . $endDate);
    }
}
