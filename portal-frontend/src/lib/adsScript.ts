/**
 * Google Ads-skriptet som ägaren klistrar in en gång i annonskontot (Verktyg > Åtgärder i bulk > Skript).
 * Det körs varje natt, hämtar kostnad per dag och kampanj för de senaste dagarna och skickar dem till portalen.
 * Nyckeln (apiKey) visas bara när den skapas; portalen sparar bara ett hashvärde av den.
 */
export function adsScriptText(url: string, apiKey: string): string {
  return `// MBP Portal: skickar Google Ads-kostnad (per dag och kampanj) till personalportalen.
// Schemalägg skriptet att köras varje dag (t.ex. kl. 04:00). Det skickar om de senaste dagarna varje gång, så sena justeringar följer med.
// Första gången: sätt DAGAR_BAKAT till 400 för att hämta historik, kör en gång, och sätt tillbaka till 35.
var PORTAL_URL = '${url}';
var API_KEY = '${apiKey}';
var DAGAR_BAKAT = 35;

function main() {
  var account = AdsApp.currentAccount();
  var tz = account.getTimeZone();
  var fmt = function (d) { return Utilities.formatDate(d, tz, 'yyyy-MM-dd'); };
  var end = new Date();
  var start = new Date(end.getTime() - DAGAR_BAKAT * 24 * 60 * 60 * 1000);

  var query = 'SELECT campaign.id, campaign.name, segments.date, metrics.cost_micros, metrics.clicks, metrics.impressions, metrics.conversions ' +
    'FROM campaign WHERE segments.date BETWEEN \\'' + fmt(start) + '\\' AND \\'' + fmt(end) + '\\' AND metrics.impressions > 0';
  var rows = [];
  var it = AdsApp.search(query);
  while (it.hasNext()) {
    var r = it.next();
    rows.push({
      date: r.segments.date,
      campaignId: String(r.campaign.id),
      campaign: r.campaign.name,
      costMicros: Number(r.metrics.costMicros),
      clicks: Number(r.metrics.clicks),
      impressions: Number(r.metrics.impressions),
      conversions: Number(r.metrics.conversions)
    });
  }

  var saved = 0;
  for (var i = 0; i < rows.length; i += 500) {
    var res = UrlFetchApp.fetch(PORTAL_URL, {
      method: 'post',
      contentType: 'application/json',
      headers: { 'X-MBP-Ads-Key': API_KEY },
      payload: JSON.stringify({ currency: account.getCurrencyCode(), rows: rows.slice(i, i + 500) }),
      muteHttpExceptions: true
    });
    if (res.getResponseCode() !== 200) {
      throw new Error('Portalen svarade ' + res.getResponseCode() + ': ' + res.getContentText());
    }
    saved += JSON.parse(res.getContentText()).saved;
  }
  Logger.log('Skickade ' + rows.length + ' rader, ' + saved + ' sparades.');
}
`
}
