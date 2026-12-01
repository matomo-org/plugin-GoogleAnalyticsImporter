/*!
 * Piwik - free/libre analytics platform
 *
 * GA importer tests
 *
 * @link http://piwik.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

describe("GoogleAnalyticsImporterGA4", function () {
    this.timeout(0);

    this.fixture = 'Piwik\\Plugins\\GoogleAnalyticsImporter\\tests\\Fixtures\\MockApiResponsesGA4';

    var url = "?module=GoogleAnalyticsImporter&action=index&idSite=1&period=day&date=yesterday";

    // type into a field with real keyboard events and verify the value arrived
    // (a freshly rendered field sometimes swallows the first characters);
    // values set programmatically do not reach the Vue model
    async function typeFieldValue(selector, text) {
        let actual;
        for (let attempt = 0; attempt < 3; attempt++) {
            await (await page.$(selector)).type(text);
            await page.waitForTimeout(100);
            actual = await page.evaluate(
                (selector) => document.querySelector(selector).value,
                selector
            );
            if (actual === text) {
                return;
            }
            await page.evaluate((selector) => {
                document.querySelector(selector).value = '';
            }, selector);
        }

        throw new Error(`Could not type "${text}" into ${selector}, last value was "${actual}"`);
    }

    // selects bind v-model to the real <select>, so a native change event works
    async function setSelectValue(selector, value) {
        await page.evaluate((selector, value) => {
            const el = document.querySelector(selector);
            el.value = value;
            el.dispatchEvent(new Event('change', { bubbles: true }));
        }, selector, value);
    }

    // Submitting the form navigates, and .pageWrap exists before its contents are
    // rendered into it, so a capture taken straight away is an empty strip.
    async function waitForPageContent() {
        await page.waitForFunction(() => {
            const wrap = document.querySelector('.pageWrap');
            return wrap && wrap.getBoundingClientRect().height > 100;
        });
    }

    // the import runs in a background process, so reload until its row reaches the expected state
    async function reloadUntilImportRowHas(selector, timeoutMs) {
        const start = Date.now();
        while (true) {
            await page.reload();
            await page.waitForSelector('.importStatusesTable tbody tr');

            if (await page.$(`.importStatusesTable tbody td.actions > ${selector}`)) {
                return;
            }

            if (Date.now() - start > timeoutMs) {
                throw new Error(`timeout waiting for ${selector} in the import status row`);
            }

            await page.waitForTimeout(2000);
        }
    }

    async function removeStartResumeFinishTime() {
        await page.evaluate(() => $('td.import-start-finish-times').html(''));
    }

    async function updateStatusToStartedIfOnGoing() {
        await page.evaluate(() => {
            var status = $('.importStatusesTable tbody td.status:first').text();
            if (status && status.trim() === 'ongoing') {
                $('.importStatusesTable tbody td.status:first').html('started');
            }
        });
    }

    it("should load the settings correctly", async function () {
        await page.goto(url);

        const content = await page.$('.pageWrap');
        expect(await content.screenshot()).to.matchImage('load');
    });

    it("should load the settings correctly with GA4 option selected", async function () {
        await page.goto(url);

        // there is no importer selection radio — GA4 is the only importer on
        // this page, so this matches the load screenshot by design
        const content = await page.$('.pageWrap');
        expect(await content.screenshot()).to.matchImage('load_ga4');
    });

    it("should start an import properly", async function () {
        await typeFieldValue('input#startDateGA4', '2019-06-27');
        await typeFieldValue('input#endDateGA4', '2019-07-02');
        await typeFieldValue('input#propertyIdGA4', 'properties/12345');
        await typeFieldValue('div[name=streamIds] input.control_text', 'streamId1');
        await typeFieldValue('div[name=extraCustomDimensionsGA4] input.control_text', 'userAgeBracket');
        await setSelectValue('div[name=extraCustomDimensionsGA4] select', 'string:visit');
        await page.click('[name=isVerboseLoggingEnabledGA4] label');

        await page.click('#startImportSubmitGA4');
        await page.waitForNetworkIdle();
        await page.waitForSelector('.pageWrap');

        await removeStartResumeFinishTime();
        await updateStatusToStartedIfOnGoing();

        const content = await page.$('.pageWrap');
        expect(await content.screenshot()).to.matchImage('start_import');
    });

    it('should show the error in the UI when an import fails', async function () {
        await reloadUntilImportRowHas('a.icon-play', 70000);

        await removeStartResumeFinishTime();

        const content = await page.$('.pageWrap');
        expect(await content.screenshot()).to.matchImage('errored_import');
    });

    it('should manually resume an import when the resume button is clicked', async function () {
        await page.click('td.actions > a.icon-play');
        await page.waitForNetworkIdle();
        await page.waitForSelector('.pageWrap');

        await removeStartResumeFinishTime();

        const content = await page.$('.pageWrap');
        expect(await content.screenshot()).to.matchImage('resumed_import');
    });

    it('should schedule a re-import when the modal is used', async function () {
        await reloadUntilImportRowHas('a.icon-play', 90000);

        await page.click('#reimport-date-range');

        await page.waitForSelector('#openScheduleReimportModal', { visible: true });
        await page.type('#re-import-start-date', '2022-06-02');
        await page.type('#re-import-end-date', '2022-06-02');

        await page.click('#scheduleReimportSubmit');
        await page.waitForNetworkIdle();
        await page.waitForSelector('.pageWrap');

        await removeStartResumeFinishTime();

        const content = await page.$('.pageWrap');
        expect(await content.screenshot()).to.matchImage('reimport_range');
    });

    it("should show that the import finished when the import finishes", async function () {
        await reloadUntilImportRowHas('a.icon-delete', 14 * 60 * 1000);

        await removeStartResumeFinishTime();

        const content = await page.$('.pageWrap');
        expect(await content.screenshot()).to.matchImage('finished_import');
    });

    it('should remove the status when the trash icon is clicked', async function () {
        await page.click('td.actions > a.icon-delete');
        await page.waitForNetworkIdle();
        await page.waitForSelector('.pageWrap');

        await removeStartResumeFinishTime();

        const content = await page.$('.pageWrap');
        expect(await content.screenshot()).to.matchImage('removed_import');
    });

    it('should remove client configuration when the button is pressed', async function () {
        await page.click('#removeConfigForm button[type=submit]');
        await page.waitForNetworkIdle();
        await page.waitForSelector('.pageWrap');
        await waitForPageContent();

        await page.waitForSelector('.gaImporterConfigureConnection__card');
        expect(await page.$$eval('.gaImporterConfigureConnection__card', (cards) => cards.length)).to.equal(3);
        const configValues = await page.$$eval('.gaImporterConfigureConnection__configValue', (values) => values.map((value) => value.textContent.trim()));
        expect(configValues).to.have.lengthOf(2);
        expect(configValues[1]).to.match(/^https?:\/\/[^?]+\/index\.php\?module=GoogleAnalyticsImporter&action=processAuthCode$/);
        expect(configValues[1].startsWith(configValues[0] + '/')).to.equal(true);

        await removeStartResumeFinishTime();

        const content = await page.$('.pageWrap');
        expect(await content.screenshot()).to.matchImage('removed_client_config');
    });
});
