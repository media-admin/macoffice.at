/**
 * Öffnungsstatus im Top-Header: Punkt grün (offen), orange (15 Min. vor Öffnung/Schluss), rot (geschlossen).
 *
 * Die Zeitfenster kommen aus PHP (data-opening-hours, inc/opening-hours.php) und gelten in Wiener Zeit,
 * unabhängig von der Zeitzone des Besuchers. Der Status wird beim Laden, danach jede halbe Minute und beim
 * Zurückkehren auf den Tab neu berechnet (der serverseitige Startwert kann durch Seiten-Caching veraltet sein).
 */
const WEEKDAYS = { Mon: 1, Tue: 2, Wed: 3, Thu: 4, Fri: 5, Sat: 6, Sun: 7 };
const STATES = ['open', 'closing-soon', 'opening-soon', 'closed'];

function viennaNow(tz) {
  const parts = new Intl.DateTimeFormat('en-GB', {
    timeZone: tz,
    weekday: 'short',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
    hourCycle: 'h23',
  }).formatToParts(new Date());
  const get = (type) => parts.find((p) => p.type === type)?.value;
  return {
    dow: WEEKDAYS[get('weekday')],
    date: `${get('year')}-${get('month')}-${get('day')}`,
    minute: parseInt(get('hour'), 10) * 60 + parseInt(get('minute'), 10),
  };
}

function computeStatus(cfg) {
  const now = viennaNow(cfg.tz);
  if ((cfg.closed || []).includes(now.date)) return 'closed';

  let status = 'closed';
  for (const slot of cfg.slots) {
    if (!slot.d.includes(now.dow)) continue;
    if (now.minute >= slot.o && now.minute < slot.c) {
      return slot.c - now.minute <= cfg.soon ? 'closing-soon' : 'open';
    }
    if (now.minute < slot.o && slot.o - now.minute <= cfg.soon) status = 'opening-soon';
  }
  return status;
}

export default function initOpeningHours() {
  const root = document.querySelector('[data-opening-hours]');
  const dot = root?.querySelector('[data-opening-status]');
  if (!root || !dot) return;

  let cfg;
  try {
    cfg = JSON.parse(root.dataset.openingHours);
  } catch (err) {
    console.error('[OpeningHours] Ungültige Daten:', err);
    return;
  }

  const update = () => {
    const status = computeStatus(cfg);
    const label = cfg.labels[status];
    STATES.forEach((s) => dot.classList.toggle(`opening-status--${s}`, s === status));
    dot.setAttribute('aria-label', label);
    dot.setAttribute('title', label);
  };

  update();
  setInterval(update, 30000);
  document.addEventListener('visibilitychange', () => {
    if (!document.hidden) update();
  });
}
