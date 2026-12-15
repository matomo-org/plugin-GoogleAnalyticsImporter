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
use Piwik\Tests\Framework\Mock\FakeAccess;
use Piwik\Tests\Framework\TestCase\IntegrationTestCase;

/**
 * @group GoogleAnalyticsImporter
 * @group GoogleAnalyticsImporter_Integration
 */
class GoogleAnalyticsImporterTest extends IntegrationTestCase
{
    private $originalGet;

    public function setUp(): void
    {
        parent::setUp();
        $this->originalGet = $_GET;
        FakeAccess::clearAccess(true);
        Fixture::createWebsite('2015-01-02');
    }
    public function tearDown(): void
    {
        $_GET = $this->originalGet;
        FakeAccess::clearAccess();
        parent::tearDown();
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
    /**
     * @dataProvider getAccessWithoutViewAccessToSite1
     */
    public function test_addImportedDateRangesForSite_outputsNothingWithoutViewAccess(string $identity, array $idSitesView)
    {
        Fixture::createWebsite('2015-01-02');
        $this->setImportedDateRange('2019-04-03', '2019-08-21');
        FakeAccess::clearAccess(\false, [], $idSitesView, $identity);
        $_GET['idSite'] = '1';

        $this->assertSame('', $this->getImportedDateRangesJs());
    }
    public static function getAccessWithoutViewAccessToSite1(): array
    {
        return [
            'anonymous' => ['anonymous', []],
            'view access to another site' => ['someUser', [2]],
        ];
    }
    /**
     * @dataProvider getAccessWithViewAccessToSite1
     */
    public function test_addImportedDateRangesForSite_outputsImportedDateRangeWithViewAccess(bool $superUser, array $idSitesAdmin, array $idSitesView, array $idSitesWrite)
    {
        $this->setImportedDateRange('2019-04-03', '2019-08-21');
        FakeAccess::clearAccess($superUser, $idSitesAdmin, $idSitesView, 'someUser', $idSitesWrite);
        $_GET['idSite'] = '1';

        $out = $this->getImportedDateRangesJs();
        $this->assertStringContainsString('piwik.importedFromGoogleStartDate = "2019-04-03";', $out);
        $this->assertStringContainsString('piwik.importedFromGoogleEndDate = "2019-08-21";', $out);
    }
    public static function getAccessWithViewAccessToSite1(): array
    {
        return [
            'view' => [\false, [], [1], []],
            'write' => [\false, [], [], [1]],
            'admin' => [\false, [1], [], []],
            'super user' => [\true, [], [], []],
        ];
    }
    /**
     * @dataProvider getInvalidIdSites
     */
    public function test_addImportedDateRangesForSite_outputsNothingWithoutValidIdSite(?string $idSite)
    {
        $this->setImportedDateRange('2019-04-03', '2019-08-21');
        if ($idSite !== null) {
            $_GET['idSite'] = $idSite;
        }

        $this->assertSame('', $this->getImportedDateRangesJs());
    }
    public static function getInvalidIdSites(): array
    {
        return [
            'missing' => [null],
            'not an integer' => ['1abc'],
            'zero' => ['0'],
        ];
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
        [$props, $client] = $this->runAsRequestTo($requestUri, function () {
            $props = GoogleAnalyticsImporter::getConfigureConnectProps('nonce');
            $client = new Client();
            $this->configureClientWithRedirectUri($client, $props['authorizedRedirectUrl']);
            return [$props, $client];
        });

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

    public function testConfigureClientRejectsUnregisteredRedirectUriAndNamesTheDisplayedOne()
    {
        Fixture::loadAllTranslations();
        try {
            $message = $this->runAsRequestTo('/matomo/?module=GoogleAnalyticsImporter&action=index', function () {
                try {
                    $this->configureClientWithRedirectUri(new Client(), 'https://analytics.example.com/elsewhere/index.php?module=GoogleAnalyticsImporter&action=processAuthCode');
                } catch (\Exception $e) {
                    return $e->getMessage();
                }
                return null;
            });
        } finally {
            Fixture::resetTranslations();
        }

        $this->assertNotNull($message, 'configureClient() accepted an unregistered redirect URI');
        $this->assertStringContainsString('"https://analytics.example.com/matomo/index.php?module=GoogleAnalyticsImporter&action=processAuthCode"', $message);
    }

    /**
     * Runs $callback as a request to $requestUri on analytics.example.com, with Matomo's stored URL on another host
     * so the piwik_url fallback cannot satisfy the redirect URI check.
     */
    private function runAsRequestTo(string $requestUri, callable $callback)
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
        Option::set(SettingsPiwik::OPTION_PIWIK_URL, 'https://other.example.org/');

        try {
            return $callback();
        } finally {
            $_SERVER = $serverBackup;
            $_GET = $getBackup;
            Config::getInstance()->General = $generalBackup;
        }
    }

    private function configureClientWithRedirectUri(Client $client, string $redirectUri): void
    {
        $authorization = StaticContainer::get(Authorization::class);
        $authorization->saveConfig(json_encode(['web' => [
            'client_id' => 'id',
            'client_secret' => 'secret',
            'redirect_uris' => [$redirectUri],
        ]]));
        $authorization->configureClient($client);
    }

    /**
     * @return GoogleAnalyticsImporter
     */
    private function getPlugin()
    {
        return Manager::getInstance()->getLoadedPlugin('GoogleAnalyticsImporter');
    }
    private function getImportedDateRangesJs(): string
    {
        $out = '';
        $this->getPlugin()->addImportedDateRangesForSite($out);
        return $out;
    }
    private function setImportedDateRange(string $startDate, string $endDate)
    {
        $optionName = ImportStatus::IMPORTED_DATE_RANGE_PREFIX . 1;
        Option::set($optionName, $startDate . ',' . $endDate);
    }
    public function provideContainerConfig()
    {
        return [
            'Piwik\Access' => new FakeAccess(),
        ];
    }
}
