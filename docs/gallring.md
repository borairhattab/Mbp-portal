# Automatisk gallring av personuppgifter (niptonline)

Byggd 2026-12-30 för integritetspolicyn punkt 7. Kod: `wordpress-plugin/mbp-portal-api/includes/gallring.php`. Test: `php tests/gallring/test_gallring.php`. Deploy: `tools/deploy-gallring.sh`.

## Regler (beslutade av ägaren 2026-12-29)
| Vad | När | Villkor |
|---|---|---|
| **Hälsodeklaration** (B2) | 30 dagar efter senaste journalposten | Hälsodeklarationen skickad till Vivi Care och **alla** poster signerade. Hoppas över om patienten har den öppnad för rättelse. |
| **Personnummer** inkl. maskerat (B2) | Som hälsodeklarationen, men först när ärendet är avslutat | Provsvar och kön-PDF låses upp med personnumret, så det får inte tas bort innan leveransen är klar. Backstopp: 12 månader efter journalföringen även om ärendet aldrig avslutats. |
| **SMS, samtalslogg, meddelanden** (B1) | 12 månader efter "Avsluta ärende" | Tabellerna `mbp_portal_messages` och `mbp_portal_telephony_log`, rader för ordern. Samtal/SMS utan koppling till en order rörs inte. |
| **Orderns kunduppgifter** (B3) | Efter utgången av det sjunde året efter köpet | WooCommerces anonymisering (`WC_Privacy_Erasers`). Första träffen 2034 för 2026 års ordrar. |

Kvar efter gallring: ordernummer, belopp, journalposternas id (`_mbp_vivi_records`, så ordern kan kopplas till journalen i Vivi), orderanteckningar och åtkomstloggen. Journalen i Vivi Care är den lagringspliktiga kopian (10 år) och söks där på personnummer eller namn.

Gäller bara ordrar med `_mbp_brand = niptonline`. Provitalia och minablodprover.se rörs aldrig.

## Brytare
WordPress-optionen `mbp_gallring_mode` (på minablodprover.se-servern):
- `dry` (standard): räknar och loggar, **raderar inget**. Resultatet ligger i optionen `mbp_gallring_last` (bara antal).
- `on`: raderar på riktigt.
- `off`: gör ingenting.

```
cd public_html && wp option get mbp_gallring_last
wp option update mbp_gallring_mode on     # först efter att ägaren sett torrkörningens siffror
wp option update mbp_gallring_mode dry    # tillbaka
```
Körs dagligen via cron `mbp_gallring_daily`. Varje radering skrivs i åtkomstloggen (`GALLRING-HD`, `GALLRING-PNR`, `GALLRING-MEDDELANDEN`, `GALLRING-ORDER`, användare "System (gallring)") och som orderanteckning. Raderingen kan inte ångras: ta backup av databasen innan läget sätts till `on`.

## Rollback
`tools/deploy-gallring.sh rollback <backupmapp>` (backupmappen skrivs ut vid deploy, `mbp-backups/gallring-<tid>` på servern). Tar bort `gallring.php` och återställer de två andra filerna.
