/**
 * Produktseite: markiert die Zusammenfassung ab 2 Stück, damit die Summenzeile des Merkzettel-Plugins
 * (.mlw-price-total) erst dann erscheint. Delegiert, unabhängig von der Ladereihenfolge des Plugin-Skripts.
 */
export default function initQuantityTotalToggle() {
  const selector = '.mlw-wishlist-qty__input';

  const update = (input) => {
    input.closest('.summary')?.classList.toggle('has-multiple-qty', parseInt(input.value, 10) > 1);
  };

  ['input', 'change'].forEach((type) => {
    document.addEventListener(type, (event) => {
      if (event.target.matches?.(selector)) update(event.target);
    });
  });

  // Vom Browser wiederhergestellte Werte (Zurück-Navigation)
  document.querySelectorAll(selector).forEach(update);
  window.addEventListener('pageshow', () => document.querySelectorAll(selector).forEach(update));
}
