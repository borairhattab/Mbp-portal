# MBP Portal — Driftsättning

## Förutsättningar
- WordPress med WooCommerce på `minablodprover.se` (redan installerat)
- Plugin `mbp-pnr-report` aktivt
- Portalen nås som en undermapp på huvuddomänen: `minablodprover.se/portal` (ingen egen subdomän — frontend och API delar origin, så ingen CORS-konfiguration krävs för produktionstrafik)
- Node.js installerat lokalt (för att bygga React-appen)

---

## Steg 1 – Ladda upp WordPress-plugin

1. Logga in i Simply.com File Manager (eller via FTP)
2. Gå till `public_html/wp-content/plugins/`
3. Ladda upp hela mappen `wordpress-plugin/mbp-portal-api/`
4. Gå till WordPress Admin → Plugins → Aktivera **MBP Portal API**

> Aktivering skapar automatiskt tabellerna `mbp_portal_users` och `mbp_portal_access_log` i databasen.

---

## Steg 2 – Bygg React-appen

Öppna terminalen på din dator i mappen `portal-frontend/`:

```bash
cd portal-frontend

# Skapa env-fil (en gång)
cp .env.example .env.local
# Öppna .env.local och sätt:
# VITE_API_BASE=https://minablodprover.se

# Bygg
npm install
npm run build
```

Filen `dist/` skapas med all statisk kod.

---

## Steg 3 – Ladda upp React-appen

1. Gå till `public_html/` på Simply.com (eller skapa en ny katalog)
2. Skapa katalogen `portal/` under `public_html/` (om den inte finns)
3. Ladda upp **hela innehållet** i `dist/` (inte mappen, utan filerna inuti) till `public_html/portal/`

Strukturen ska se ut så här:
```
public_html/
  portal/
    index.html
    assets/
      index-*.js
      index-*.css
      browser-*.js
```

---

## Steg 4 – Skapa .htaccess för React-router

Skapa filen `public_html/portal/.htaccess` med:

```apache
Options -Indexes
RewriteEngine On
RewriteBase /portal/
RewriteRule ^index\.html$ - [L]
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule . /portal/index.html [L]
```

> Detta gör att alla URL:er inom portalen landar på `index.html` och React sköter routingen.

---

## Steg 5 – Verifiera CORS

Eftersom portalen ligger på `minablodprover.se/portal` och API:et på `minablodprover.se/wp-json/...` är det en same-origin-request i produktion — webbläsaren skickar ingen `Origin`-header som behöver godkännas, så CORS spelar normalt ingen roll. `MBP_PORTAL_ORIGIN`-konstanten (default i `mbp-portal-api.php`, används av `includes/cors.php`) finns ändå kvar som explicit fallback:
```php
define('MBP_PORTAL_ORIGIN', 'https://minablodprover.se');
```

Om du testar lokalt: `includes/cors.php` tillåter redan `http://localhost:5173`/`http://localhost:3000` automatiskt (se `$dev_origins` i `mbp_portal_send_cors_headers()`), ingen extra konfiguration behövs.

---

## Steg 6 – Seeda analyskatalogen

Gör ett POST-anrop med katalogdata till WordPress REST API. Du kan använda en REST-klient (t.ex. Postman) eller curl:

```bash
curl -X POST https://minablodprover.se/wp-json/mbp/v1/catalog/seed \
  -H "Content-Type: application/json" \
  -H "Cookie: mbp_session=DIN_SESSION_COOKIE" \
  -d @data/klinisk-kemi.json
```

Observera: du måste vara inloggad som ägare för att anropa seed-endpointen.

Alternativt kan du seeda direkt från portalen när du är inloggad (om det finns ett seed-knapp-gränssnitt).

---

## Steg 6b – Aktivera hälsodeklaration

Funktionen låter personal skicka en säker, engångslänk till en patient som fyller i en hälsodeklaration online. Svaren krypteras med en egen nyckel (separat från personnummer-nyckeln) innan de sparas.

1. **Skapa en krypteringsnyckel** och lägg till den i `wp-config.php` (samma fil/plats som `MBP_PNR_KEY_B64`):
   ```bash
   php -r "echo base64_encode(random_bytes(32));"
   ```
   ```php
   define('MBP_HD_KEY_B64', 'KLISTRA_IN_NYCKELN_HÄR');
   ```
   Utan denna konstant kan hälsodeklarationer varken krypteras (vid inskick) eller dekrypteras (vid granskning).

2. **Skapa en publik WordPress-sida**, t.ex. med permalänken `/halsodeklaration/`, och lägg shortcoden `[mbp_halsodeklaration]` i sidans innehåll. Sidan kräver ingen inloggning – token i länken (`?token=...`) styr åtkomsten.

3. Personal skickar länken från operatörsportalen: order → **Hälsodeklaration** → *Skicka hälsodeklaration till patient*. Länken är giltig i 7 dagar och kan bara användas en gång.

4. Efter att personal fört in svaren i journalsystemet (Giddir): klicka **Radera (inlagt i journal)** i samma vy för att permanent ta bort den krypterade datan, i linje med GDPR/Patientdatalagen.

> Innehållet i formuläret (frågorna) definieras i `wordpress-plugin/mbp-portal-api/includes/hd-schema.php`. Låt ansvarig läkare/klinisk personal göra en slutgranskning av frågorna innan skarp drift.

---

## Steg 7 – Skapa första ägarkontot

Eftersom det inte finns publik registrering skapas det första kontot via ett PHP-script.

**Alternativ A – WP CLI (om tillgängligt på Simply.com):**
```bash
wp eval 'mbp_portal_create_first_agare("Ditt Namn", "din@email.se", "VäljEttStarktLösenord");'
```

**Alternativ B – Engångsskript via file manager:**

1. Skapa filen `public_html/mbp-seed-user.php` med:

```php
<?php
require_once __DIR__ . '/wp-load.php';

// Ändra dessa värden:
$name     = 'Ditt Namn';
$email    = 'din@email.se';
$password = 'VäljEttStarktLösenord123!';

global $wpdb;
$table = $wpdb->prefix . 'mbp_portal_users';

$exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE email = %s", $email));
if ($exists) {
    echo 'Användare finns redan.';
} else {
    $wpdb->insert($table, [
        'name'          => $name,
        'email'         => $email,
        'password_hash' => password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]),
        'role'          => 'agare',
        'status'        => 'active',
        'created_at'    => current_time('mysql'),
    ]);
    echo 'Ägare skapad med ID: ' . $wpdb->insert_id;
}
```

2. Öppna `https://minablodprover.se/mbp-seed-user.php` i webbläsaren
3. **Ta bort filen omedelbart** efter att kontot skapats

---

## Steg 8 – Konfigurera 2FA

1. Logga in på `https://minablodprover.se/portal` med e-post och lösenord
2. Gå till **Inställningar → Säkerhet & 2FA**
3. Klicka **Aktivera 2FA** och scanna QR-koden med Microsoft Authenticator
4. Bekräfta med koden från appen

---

## Steg 9 – Bjud in övriga användare

1. Logga in som ägare
2. Gå till **Inställningar → Användare**
3. Klicka **Bjud in användare** – fyll i namn, e-post och roll
4. Inbjudningslänk skickas till användarens e-post
5. Användaren sätter lösenord och konfigurerar 2FA

---

## Miljövariabler

| Variabel | Värde | Var |
|---|---|---|
| `VITE_API_BASE` | `https://minablodprover.se` | `portal-frontend/.env.local` |
| `MBP_PORTAL_ORIGIN` | `https://minablodprover.se` | `mbp-portal-api.php` |
| `MBP_HD_KEY_B64` | `base64_encode(random_bytes(32))` | `wp-config.php` |

---

## Felsökning

**CORS-fel i konsolen:**
- Kontrollera att `MBP_PORTAL_ORIGIN` matchar exakt (inga avslutande snedstreck)
- Kontrollera att WordPress-plugin är aktiverat

**Cookie sätts inte:**
- WordPress måste köras på HTTPS för att `Secure`-attributet ska fungera
- Kontrollera att `Domain=.minablodprover.se` matchar subdomänen

**"Unauthorized" vid API-anrop:**
- Sessionen kan ha gått ut (8 timmar, eller 30 dagar med "Kom ihåg mig")
- Logga in igen

**Byggfel:**
- Kontrollera att Node.js ≥ 18 är installerat: `node --version`
- Kör `npm install` innan `npm run build`

---

## Uppdatera portalen

1. Gör ändringar lokalt
2. Kör `npm run build` i `portal-frontend/`
3. Ladda upp innehållet i `dist/` till `public_html/portal/` (skriv över befintliga filer)

WordPress-plugin uppdateras genom att ladda upp de ändrade PHP-filerna via file manager.
