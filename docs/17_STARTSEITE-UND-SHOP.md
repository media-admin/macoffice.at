# Startseite, Shop und Suche (macoffice.at)

Stand: 22.12.2026

## Startseite

Template: `themes/macoffice/front-page.php`, Felder: ACF-Gruppe „Startseite“ (`macoffice-project/acf-json/group_front_page.json`).

| Bereich | Inhalt | Darstellung |
|---|---|---|
| Quick Tipps | Beiträge der Kategorie `quick-tipps` | Slider |
| Neuheiten | Beiträge der Kategorie `neuheiten` | Raster |
| Lieblingsprodukte | Beiträge der Kategorie `lieblingsprodukte` | Raster |
| Produktfamilien, Leistungen, FAQ, Über uns | Shop-Kategorien, ACF, FAQ-Beiträge | wie bisher |

- **Reihenfolge und Sichtbarkeit:** Feld „Reihenfolge der Bereiche“ (`fp_sections`). Zeilen an der Nummer ziehen, Schalter „Anzeigen“. Standard-Reihenfolge in `inc/acf-config.php`.
- **Hintergründe:** wechseln automatisch nach Position (`home-section--alt`), „Leistungen“ ist immer dunkel. Leere Bereiche werden nicht ausgegeben.

## Produktkarte und Produktseite

| Produktkarte | Produktseite |
|---|---|
| Titel, Preis, MwSt., Art.-Nr., Lieferstatus, Button | Titel, Art.-Nr., Preis, MwSt., Lieferstatus, Button |

- Ist Germanized aktiv, kommt der MwSt.-Hinweis von Germanized.
- „Gesamt (x Stück)“ erscheint erst ab 2 Stück (`assets/src/js/components/quantity-total.js`).
- Brotkrumen: „Produkte“ wird auf Produkt-, Kategorie- und Schlagwortseiten ergänzt (`inc/woocommerce.php`).

## Merkzettel

- Zähler im Hauptmenü als Text (`media-lab-woocommerce` ab 2.48.0, **Anfragen > Einstellungen > Navigation**).
- Teilen-Leiste abgeschaltet (**Anfrage-Einstellungen > Teilen**, ab 2.49.0). Beides setzt `scripts/seed-shop.php`.

## Weitere Anpassungen

- Suchergebnisse: Suchbegriff steht mobil in eigener Zeile (`search.php`).
- Preisfilter: Ist „Preis“ die einzige Filtergruppe, öffnet das Menü nach rechts.
- Einzelbeiträge: Beitragsbild ohne Hintergrund und Rahmen.

## Nach dem Deployment

1. `npm run build` und `themes/macoffice/assets/dist/` per SFTP hochladen (liegt nicht im Repo).
2. ACF: Feldgruppe „Startseite“ synchronisieren, falls angeboten.
3. Beitragskategorie „Quick Tipps“ (`quick-tipps`) anlegen.
4. `wp --path=cms eval-file scripts/seed-shop.php`
5. WP Fastest Cache: „Delete Cache and Minified CSS/JS“.
