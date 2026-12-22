# macoffice Plugin

Project-specific CPTs, taxonomies, and ACF fields for client websites.

## What's Included

- **Custom Post Types**: Team, Project, Job, Service, Testimonial, FAQ, Hero Slides, Carousel, Maps
- **Taxonomies**: Project Categories, Service Categories, Job Categories, Job Types, Job Locations, etc.
- **ACF Field Groups**: 11 field groups (65 fields total) stored as JSON

## Usage

### For Each New Client Project:

1. Duplicate this plugin folder
2. Rename to `client-name-project` (e.g., `acme-corp-project`)
3. Update plugin header in main PHP file
4. Activate for client site
5. Customize CPTs/ACF as needed

## Customization

Add/remove CPTs in `inc/custom-post-types.php`
Add/remove taxonomies in `inc/taxonomies.php`
ACF fields auto-load from `acf-json/`

## Mediathek nach dem Artikel-Import aufräumen

`inc/media-autoclean.php`: legt doppelte, unbenutzte Bilder (gleichnamige, gleich große, verwendete Kopie vorhanden) in den
WordPress-Papierkorb. Läuft per WP-Cron 15 Minuten nach dem Ende eines WP-All-Import-Laufs; Status, Protokoll und die Knöpfe
„Testlauf“ und „Jetzt aufräumen“ unter Werkzeuge > Medien-Aufräumen. Nie endgültiges Löschen.

Pro System (LocalDev, Staging, Live) in der `wp-config.php`:

```php
define( 'MEDIA_TRASH', true );
define( 'EMPTY_TRASH_DAYS', 30 );            // mindestens 14, sonst bricht die Automatik ab
define( 'MACOFFICE_MEDIA_AUTOCLEAN', true ); // Schalter für die Automatik (Standard: aus)
// optional: MACOFFICE_MEDIA_AUTOCLEAN_IMPORTS (array), _LIMIT (200), _MAX (500), _MIN_AGE (3600)
```

## Dependencies

Requires: Media Lab Agency Core plugin

Keine Composer-Abhängigkeiten — kein `composer.json`/`composer.lock`
vorhanden. Scaffold-Plugin, keine eigene Logik über CPT-/Taxonomie-/
ACF-Registrierung hinaus. (Ausnahme im Starter Kit: `media-lab-backup`,
das phpseclib3 für SSH-Key-Auth benötigt.)

## Version

1.0.0

