import {
  $,
  addClass,
  parents,
  removeClass,
} from 'uikit/src/js/util';
import UIkit from 'uikit/src/js/uikit';

export default {
  args: [
    'promptType',
    'textareaId',
    'spinnerId',
    'aiToolsId',
  ],

  props: {
    promptType: String,
    textareaId: String,
    spinnerId: String,
    aiToolsId: String,
    resultText: String,
  },

  data: {
    textContainer: null,
    spinner: null,
    modal: null,
    acceptButton: null,
    resultText: null,
  },

  computed: {
    textarea() {
      return $(this.textareaId);
    },
    spinner() {
      return $(this.spinnerId);
    },
    modal() {
      return $(`${this.textareaId}-modal`);
    },
    textContainer() {
      return $(`${this.textareaId}-text`);
    },
    acceptButton() {
      return $(`${this.textareaId}-accept-button`);
    },
  },

  events: [
    {
      name: 'click',

      el() {
        return this.$el;
      },

      handler(e) {
        e.preventDefault();

        // Hide dropdown
        const dropdown = parents(e.target, '.uk-dropdown');
        UIkit.dropdown(dropdown[0]).hide();

        // Send prompt
        this.sendPrompt();
      },
    },
    {
      name: 'click',

      el() {
        return this.acceptButton;
      },

      handler(e) {
        e.preventDefault();

        // Set value and hide modal
        if (this.resultText) {
          this.textarea.value = this.resultText;
          UIkit.modal(this.modal).hide();

          this.resultText = null;
        }
      },
    },
  ],

  methods: {
    sendPrompt() {
      removeClass(this.spinner, 'uk-hidden');

      // Collect data as formData
      const formData = new FormData();
      formData.append('name', this.aiToolsId);
      formData.append('text', this.textarea.value);
      formData.append('type', 'frontend');
      formData.append('promptType', this.promptType);

      // Send prompt
      fetch('/pimcore-ai-tools/prompts/text', {
        method: 'POST',
        body: formData,
      }).then((response) => response.json().then(
        (data) => ({ ok: response.ok, data }),
        () => ({ ok: response.ok, data: null }),
      )).then(({ ok, data }) => {
        // Remove spinner
        addClass(this.spinner, 'uk-hidden');

        // On an error response show a readable message instead of rendering "undefined"
        if (!ok || !data || typeof data.result !== 'string') {
          // Error state: clear any earlier result so the Accept button (guarded on
          // resultText) cannot insert stale or error content into the textarea.
          this.resultText = null;
          this.textContainer.textContent = (data && data.error) ? data.error : 'An error occurred.';
          UIkit.modal(this.modal).show();
          return;
        }

        // Set result in modal and show it (textContent: the public result is plain text)
        this.textContainer.textContent = data.result;
        UIkit.modal(this.modal).show();

        // Save result
        this.resultText = data.result;
      }).catch((error) => {
        addClass(this.spinner, 'uk-hidden');
        console.error(error);
      });
    },
  },
};
