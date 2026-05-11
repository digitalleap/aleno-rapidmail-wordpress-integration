# Aleno + RapidMail Integration

Verbindet das Aleno Booking Widget mit RapidMail über einen WordPress AJAX Endpoint. Kein SDK, kein Composer — direkte REST API Calls via `wp_remote_request`.

Wenn ein Gast über Aleno bucht und den Newsletter-Checkbox bestätigt, wird seine E-Mail in RapidMail gesucht. Existiert er bereits, wird er geupdated. Wenn nicht, wird er neu angelegt und die Aktivierungsmail wird getriggert.

---

## Was du in RapidMail vorbereiten musst

Folgende Werte werden aus dem RapidMail-Account benötigt und später als `wp_options` im WordPress-Backend hinterlegt:

1. **API-Zugangsdaten** — RapidMail → Konto → API → Username und Passwort notieren
2. **Empfängerlisten-ID** — RapidMail → Empfängerlisten → gewünschte Liste öffnen, ID aus der URL ablesen
3. **Aktivierungsmail** — sicherstellen dass in der Liste eine Aktivierungsmail (DOI) konfiguriert ist

---

## Dateien

**`rapidmail.js`**
Hört auf den Aleno Event `reservation-booked`, prüft `newsletterConfirmed` und schickt den Payload an die WordPress AJAX Action `dl_ajax_rapidmail`.

**`rapidmail-ajax.php`**
Registriert die AJAX Handler, sucht den Empfänger per E-Mail via `GET /recipients`, und führt dann entweder ein Update oder ein Create mit Aktivierungsmail durch.

**`rapidmail-settings.php`**
Registriert eine Settings-Page unter Einstellungen im WP Admin. Username und Password werden verschlüsselt gespeichert.

**`dl-crypto.php`**
Encryption-Helpers (`dl_encrypt` / `dl_decrypt`). Wird von `rapidmail-settings.php` und `rapidmail-ajax.php` benötigt.

## Konfiguration (`wp_options`)

```
rapidmail_username                 → RapidMail API Username
rapidmail_password                 → RapidMail API Password
rapidmail_recipient_list_id        → Listen-ID (Fallback)
rapidmail_aleno_recipient_list_id  → Bevorzugte Liste für Aleno-Signups (optional)
rapidmail_send_activationmail      → yes oder no (Default: yes)
```

Credentials werden nur serverseitig gelesen, nie an den Browser übergeben.

## Ablauf

1. User bucht über das Aleno Widget.
2. Aleno fired den Event `reservation-booked`.
3. `rapidmail.js` prüft `newsletterConfirmed`.
4. JS schickt den Payload an WordPress AJAX (`dl_ajax_rapidmail`).
5. PHP sucht die E-Mail per `GET /recipients?recipientlist_id=X&email=Y`.
6. Treffer → `PUT /recipients/{id}` (Update). Kein Treffer → `POST /recipients` (Create + Aktivierungsmail).
7. Ergebnis wird geloggt.

## Deploy

### 1. PHP-Dateien einbinden

```php
require_once get_template_directory() . '/integrations/aleno-rapidmail/rapidmail-settings.php';
require_once get_template_directory() . '/integrations/aleno-rapidmail/rapidmail-ajax.php';
```

### 2. JS-Datei einbinden

```php
add_action('wp_enqueue_scripts', function () {
    wp_enqueue_script(
        'rapidmail-aleno',
        get_template_directory_uri() . '/integrations/aleno-rapidmail/rapidmail.js',
        array('jquery'),
        null,
        true
    );
});
```

Alternativ `initRapidMail` aus `rapidmail.js` im eigenen JS-Bundle importieren und beim Page Load aufrufen.

### 3. AJAX URL und Nonce per `wp_localize_script` übergeben

```php
wp_localize_script('rapidmail-aleno', 'sitesettings', array(
    'ajax_url' => admin_url('admin-ajax.php'),
    'nonce'    => wp_create_nonce('dl_rapidmail_nonce'),
));
```

### 4. Einstellungen konfigurieren

WP Admin → **Einstellungen → Aleno + RapidMail**. Alle Felder dort ausfüllen und speichern. Username und Password werden verschlüsselt in der Datenbank abgelegt.

> **Hinweis:** Die Encryption basiert auf WordPress Security Keys. Werden diese in der `wp-config.php` geändert, müssen alle gespeicherten Werte neu eingetragen werden.

## Checkliste

- [ ] `rapidmail-ajax.php` im Theme/Plugin Bootstrap eingebunden
- [ ] `rapidmail.js` lädt nur auf Seiten mit Aleno Widget
- [ ] `window.sitesettings.ajax_url` ist gesetzt
- [ ] Einstellungen unter WP Admin → Einstellungen → Aleno + RapidMail ausgefüllt
- [ ] Testbuchung mit Newsletter-Einwilligung durchgeführt

## Testszenarien

- `newsletterConfirmed = false` → kein API-Call erwartet
- Neue E-Mail + Einwilligung → Empfänger anlegen + Aktivierungsmail
- Bereits vorhandene E-Mail → Empfänger updaten, kein Duplikat
- Falsche Credentials → Fehler wird geloggt
- Fehlende Listen-ID → Fehler wird vor dem API-Call geloggt

## Links

- RapidMail API Docs: https://developer.rapidmail.wiki/documentation.html

---

*Aleno und RapidMail sind eigenständige Drittanbieter-Produkte und stehen in keiner Verbindung zu Digital Leap. Diese Integration wird ohne Gewähr bereitgestellt.*

---

Made by [Digital Leap](https://digital-leap.de)
