/**
 * AppleCare+-Rechner ([shortcode_applecare]): gleiche Bedienung wie der Reparaturkostenrechner (siehe service-prices.js).
 * Modell und Vertragsart werden in das Antragsformular (Contact Form 7, Felder "modell" und "vertrag") eingetragen.
 */

import ServicePrices from './service-prices';

const PARAMS = ['ac', 'acm', 'acv'];

export default class ApplecarePrices extends ServicePrices {
  get selector() { return '.service-prices[data-calculator="applecare"]'; }
  get params() { return PARAMS; }
  get action() { return 'macoffice_ac'; }
  get valuePattern() { return /^[a-z0-9%_-]+$/; }

  syncForm() {
    const summary = this.body.querySelector('.service-prices__summary');
    const model = summary?.dataset.model || '';
    const contract = summary?.dataset.contract || '';

    document.querySelectorAll('form.wpcf7-form').forEach((form) => {
      const modelField = form.querySelector('[name="modell"]');
      const contractField = form.querySelector('[name="vertrag"]');
      if (!modelField || !contractField) return;
      // Beide Felder sind schreibgeschützt und folgen immer der Auswahl
      this.setField(modelField, model, true);
      this.setField(contractField, contract, true);
    });
  }
}
