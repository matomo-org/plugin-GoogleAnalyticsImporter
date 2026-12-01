<!--
  Matomo - free/libre analytics platform
  @link https://matomo.org
  @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
-->

<template>
  <div class="gaImporterConfigureConnection" v-if="!isNoDataPage">
    <div class="form-group row">
      <div class="col s12">
        <p>{{ translate('GoogleAnalyticsImporter_ConfigureTheImporterLabel1') }}</p>
      </div>
    </div>

    <div class="gaImporterConfigureConnection__card">
      <div class="gaImporterConfigureConnection__number">1</div>
      <div class="gaImporterConfigureConnection__body">
        <h4 class="gaImporterConfigureConnection__title">
          {{ translate('GoogleAnalyticsImporter_AdvancedStep1Title') }}
        </h4>
        <p class="gaImporterConfigureConnection__text">
          {{ translate('GoogleAnalyticsImporter_AdvancedStep1Desc') }}
        </p>

        <div class="gaImporterConfigureConnection__configList">
          <div class="gaImporterConfigureConnection__configRow">
            <span class="gaImporterConfigureConnection__configLabel">
              {{ translate('GoogleAnalyticsImporter_GoogleAuthorizedJavaScriptOrigin') }}
            </span>
            <pre
              v-copy-to-clipboard="{}"
              class="gaImporterConfigureConnection__configValue"
            >{{ authorizedJsOrigin }}</pre>
          </div>
          <div class="gaImporterConfigureConnection__configRow">
            <span class="gaImporterConfigureConnection__configLabel">
              {{ translate('GoogleAnalyticsImporter_GoogleAuthorizedRedirectUri') }}
            </span>
            <pre
              v-copy-to-clipboard="{}"
              class="gaImporterConfigureConnection__configValue"
            >{{ authorizedRedirectUrl }}</pre>
          </div>
        </div>

        <a class="btn gaImporterConfigureConnection__action" :href="faqUrl" target="_blank"
           rel="noreferrer noopener">
          {{ translate('GoogleAnalyticsImporter_StepByStepInstructions') }}
        </a>
      </div>
    </div>

    <div class="gaImporterConfigureConnection__card">
      <div class="gaImporterConfigureConnection__number">2</div>
      <div class="gaImporterConfigureConnection__body">
        <h4 class="gaImporterConfigureConnection__title">
          {{ translate('GoogleAnalyticsImporter_AdvancedStep2Title') }}
        </h4>
        <p class="gaImporterConfigureConnection__text" v-html="$sanitize(advancedStep2Desc)"></p>
      </div>
    </div>

    <div class="gaImporterConfigureConnection__card">
      <div class="gaImporterConfigureConnection__number">3</div>
      <div class="gaImporterConfigureConnection__body">
        <h4 class="gaImporterConfigureConnection__title">
          {{ translate('GoogleAnalyticsImporter_AdvancedStep3Title') }}
        </h4>
        <p class="gaImporterConfigureConnection__text">
          {{ translate('GoogleAnalyticsImporter_AdvancedStep3Desc') }}
        </p>

        <form id="configFileUploadForm" :action="manualActionUrl" method="POST"
              enctype="multipart/form-data">
          <input type="file" id="clientfile" name="clientfile" accept=".json"
                 v-on:change="processFileChange" style="display:none"/>

          <input type="hidden" name="config_nonce" :value="manualConfigNonce" />

          <button type="button" class="btn advance-upload-button gaImporterConfigureConnection__action"
                  @click="selectConfigFile()" :disabled="isUploadButtonDisabled">
            <span v-show="!isUploadButtonDisabled">
              <span class="icon-upload"></span> {{ translate('General_Upload') }}</span>
            <span v-show="isUploadButtonDisabled">
              <span class="icon-upload"></span>
              {{ translate('GoogleAnalyticsImporter_Uploading') }}
            </span>
          </button>
        </form>
      </div>
    </div>
  </div>
  <template v-else>
    <li v-html="$sanitize(getAdvanceConnectStep01Text)"></li>
    <li>
      <span v-text="translate('GoogleAnalyticsImporter_GAImportNoDataScreenStep02')"></span>
      <div class="form-group row">
        <div class="col s12 p-half-point">
          <form id="configFileUploadForm" :action="manualActionUrl" method="POST"
                enctype="multipart/form-data">
            <input type="file" id="clientfile" name="clientfile" accept=".json"
                   v-on:change="processFileChange" style="display:none"/>

            <input type="hidden" name="isNoDataPage" value="1" />
            <input type="hidden" name="config_nonce" :value="manualConfigNonce" />

            <button type="button" class="btn advance-upload-button" @click="selectConfigFile()"
                    :disabled="isUploadButtonDisabled">
              <span v-show="!isUploadButtonDisabled">
                <span class="icon-upload"></span> {{ translate('General_Upload') }}</span>
              <span v-show="isUploadButtonDisabled">
                <span class="icon-upload"></span>
                {{ translate('GoogleAnalyticsImporter_Uploading') }}
              </span>
            </button>
            <span class="system-success connected-message-successful"
                  v-if="hasClientConfiguration">
              <span class="icon-ok"></span>
              {{ translate('GoogleAnalyticsImporter_UploadSuccessful') }}
            </span>
          </form>
        </div>
      </div>
    </li>
    <li>
      <span v-html="$sanitize(getAdvanceConnectStep03Text)"></span>
      <div class="complete-note-warning"
           v-html="$sanitize(getOauthCompleteWarningMessage)"></div>
      <form target="_blank" method="post" :action="authorizeUrl">
        <input type="hidden" name="auth_nonce" :value="forwardToAuthNonce" />
        <button :disabled="hasClientConfiguration === false"
                v-text="getAuthorizeText"
                type="submit" class="btn btn-forward-to-Oauth">
        </button>
        <span class="system-success connected-message-successful"
              v-if="hasClientConfiguration && isConfigured">
          <span class="icon-ok"></span>
          {{ translate('GoogleAnalyticsImporter_AccountsConnectedSuccessfully') }}
        </span>
      </form>
    </li>
    <li v-html="$sanitize(getAdvanceConnectStep04Text)"></li>
    <li v-text="translate('GoogleAnalyticsImporter_GAImportNoDataScreenStep06GA4')"></li>
    <li v-html="$sanitize(getAdvanceConnectStep07Text)"></li>
    <li v-html="$sanitize(getAdvanceConnectStep08Text)"></li>
    <li v-text="translate('GoogleAnalyticsImporter_GAImportNoDataScreenStep09')"></li>
  </template>
</template>

<script lang="ts">
import { defineComponent } from 'vue';
import {
  translate,
  externalLink,
  CopyToClipboard,
} from 'CoreHome';

export default defineComponent({
  directives: {
    CopyToClipboard,
  },
  // CommonConnect passes every connect prop, including ones only ConnectAccounts' override uses
  inheritAttrs: false,
  data() {
    return {
      isSelectingFile: false,
      isUploading: false,
    };
  },
  props: {
    manualConfigNonce: {
      type: String,
      required: true,
    },
    manualActionUrl: {
      type: String,
      required: true,
    },
    isNoDataPage: Boolean,
    hasClientConfiguration: Boolean,
    indexActionUrl: {
      type: String,
      required: true,
    },
    authorizeUrl: String,
    forwardToAuthNonce: String,
    isConfigured: Boolean,
    authorizedJsOrigin: String,
    authorizedRedirectUrl: String,
    faqUrl: String,
  },
  methods: {
    selectConfigFile() {
      this.isSelectingFile = true;
      const fileInput = document.getElementById('clientfile');
      if (fileInput) {
        fileInput.click();
      }
    },
    processFileChange() {
      const fileInput = document.getElementById('clientfile') as HTMLInputElement;
      const configFileUploadForm = document.getElementById('configFileUploadForm') as HTMLFormElement;
      if (fileInput && fileInput.value && configFileUploadForm) {
        this.isUploading = true;
        configFileUploadForm.submit();
      }
    },
    checkForCancel() {
      // If we're not in currently selecting a file or if we're uploading, there's no point checking
      if (!this.isSelectingFile || this.isUploading) {
        return;
      }

      // Check if the file is empty and change back from selecting status
      const fileInput = document.getElementById('clientfile') as HTMLInputElement;
      if (fileInput && !fileInput.value) {
        this.isSelectingFile = false;
      }
    },
  },
  computed: {
    advancedStep2Desc() {
      return translate(
        'GoogleAnalyticsImporter_AdvancedStep2Desc',
        '<strong>',
        '</strong>',
      );
    },
    isUploadButtonDisabled() {
      return this.isSelectingFile || this.isUploading;
    },
    getAdvanceConnectStep01Text() {
      return this.translate(
        'GoogleAnalyticsImporter_GAImportNoDataScreenStep01',
        externalLink('https://matomo.org/faq/general/set-up-google-analytics-import/'),
        '</a>',
      );
    },
    getAdvanceConnectStep03Text() {
      return this.translate(
        'GoogleAnalyticsImporter_GAImportNoDataScreenStep03',
        this.translate('GoogleAnalyticsImporter_Authorize'),
      );
    },
    getAdvanceConnectStep04Text() {
      return this.translate(
        'GoogleAnalyticsImporter_GAImportNoDataScreenStep04',
        `<a href="${this.indexActionUrl}" target="_blank" rel="noreferrer noopener">`,
        '</a>',
        externalLink('https://matomo.org/faq/general/running-the-google-analytics-import/'),
        '</a>',
      );
    },
    getAdvanceConnectStep05Text() {
      return this.translate(
        'GoogleAnalyticsImporter_GAImportNoDataScreenStep05',
        externalLink(this.indexActionUrl),
        '</a>',
      );
    },
    getAdvanceConnectStep07Text() {
      return `${this.translate(
        'GoogleAnalyticsImporter_GAImportNoDataScreenStep07',
        this.translate('GoogleAnalyticsImporter_Start'),
      )}<br><div >${this.translate('GoogleAnalyticsImporter_GAImportNoDataScreenStep07Note', '<strong>', '</strong>', this.translate('GoogleAnalyticsImporter_Start'))}</div>`;
    },
    getAdvanceConnectStep08Text() {
      return this.translate(
        'GoogleAnalyticsImporter_GAImportNoDataScreenStep08',
        `<a href="${this.indexActionUrl}" target="_blank" rel="noreferrer noopener">`,
        '</a>',
      );
    },
    getOauthCompleteWarningMessage() {
      return this.translate(
        'GoogleAnalyticsImporter_GoogleOauthCompleteWarning',
        '<strong>',
        '</strong>',
      );
    },
    getAuthorizeText() {
      if (this.isConfigured) {
        return this.translate('GoogleAnalyticsImporter_ReAuthorize');
      }
      return this.translate('GoogleAnalyticsImporter_Authorize');
    },
  },
  mounted() {
    document.body.onfocus = this.checkForCancel;
  },
});
</script>
