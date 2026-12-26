<?php
/**
 * Provtagningsställen för de lokala sidorna, kartsidan och schema-markupen.
 *
 * KÄLLA: Provio-kartans collection `galenius`. Sedan 2026-11-12 hämtas datan nattetid via
 * Provios API (niptonline-provio-sync.php, WP-cron, lagras i optionen `niptonline_provio_data`)
 * och det är den som visas. Det här filen innehåller:
 *
 *  1. niptonline_clinic_sets_static() – den GAMLA handunderhållna listan, uppdaterad
 *     2026-11-12 mot API:t. Den fyller två roller: (a) den FASTA PLACERINGEN – vilka kliniker
 *     som hör till vilken ortssida – och (b) reservdata om API-datan saknas (första körningen,
 *     API:t nere, eller om kill-switchen `niptonline_clinics_source` = 'static' är satt).
 *  2. niptonline_clinic_set_rules() – regler för att automatiskt placera NYA kliniker som dyker
 *     upp i API:t (på ort, för Stockholms stadsdelar på postnummer). Kliniker som inte matchar
 *     någon regel syns bara i kartan, och ett mejl går till ägaren.
 *  3. Hjälpfunktioner: niptonline_clinics( $key ), räknare och sammanställning.
 *
 * Varje ort ligger i ett set, så att ingen ort konkurrerar med sig själv mellan två lokala
 * sidor. Enda avsiktliga undantaget är Södertälje, som finns både i 'sodertalje' (egen sida)
 * och i 'stockholm_county' (så att Stockholmssidans länssiffra stämmer). Den mer specifika
 * sidan vinner ändå sökningen. Set som slutar på _region täcker en stads närområde.
 *
 * Kliniker som togs bort ur Provio försvinner automatiskt från sidorna. Handskriven brödtext
 * som nämner enskilda kliniker (t.ex. "samarbetar vi med X på Y-gatan") uppdateras däremot
 * inte av sig själv – det är det som mejlrapporten påminner om.
 *
 * Kill-switch: wp option update niptonline_clinics_source static   (tillbaka till live: delete)
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/** Fast placering + reservdata. Genererad 2026-11-12 ur Provios API (148 -> 147 platser). */
function niptonline_clinic_sets_static() {
    return [

      'goteborg' => [
        [ 'name' => 'Citysjukhuset +7', 'id' => '66bd917a-fa69-46d9-a26a-9b9d1cdbf379', 'addr' => 'Lilla Badhusgatan 2', 'zip' => '411 21', 'ort' => 'Göteborg' ],
        [ 'name' => 'SYNLAB Göteborg', 'id' => '0373cc1d-a21c-44fc-9c06-18e7ba8060f4', 'addr' => 'Södra Vägen 23', 'zip' => '411 35', 'ort' => 'Göteborg' ],
        [ 'name' => 'Unilabs provtagning vid Carlanderska Sjukhuset', 'id' => '8aae1aca-83fb-46e7-9517-14bfa3bf8193', 'addr' => 'Carlandersparken 1', 'zip' => '412 55', 'ort' => 'Göteborg' ],
        [ 'name' => 'Unilabs Almedal provtagning', 'id' => 'f36ecba4-338d-482d-acda-c8141bc6a075', 'addr' => 'Mölndalsvägen 30C', 'zip' => '412 63', 'ort' => 'Göteborg' ],
        [ 'name' => 'Omtanken vårdcentral, BVC & rehab - Olskroken', 'id' => 'aa675e0b-3864-451e-80ee-2cd7ca5f38d1', 'addr' => 'Hökegatan 34', 'zip' => '416 66', 'ort' => 'Göteborg' ],
        [ 'name' => 'Medpro Clinic - Kvarterskliniken Karlastaden VC', 'id' => 'ab683d4a-3580-4064-a3c4-30aadef2c1cf', 'addr' => 'Liberagatan 40', 'zip' => '417 52', 'ort' => 'Göteborg' ],
        [ 'name' => 'MACC Torslanda mobil vårdenhet', 'id' => '6b902856-a796-4c77-9cb9-08207226f33f', 'addr' => 'Torslanda Torg', 'zip' => '423 32', 'ort' => 'Torslanda' ],
      ],

      'goteborg_region' => [
        [ 'name' => 'Omtanken vårdcentral, BVC & rehab - Pedagogen Park', 'id' => 'c23dbb17-d1d5-4cfc-9e9c-b717f7325995', 'addr' => 'Kunskapsgatan 11', 'zip' => '431 44', 'ort' => 'Mölndal' ],
        [ 'name' => 'SYNLAB Mölndal, GoCo', 'id' => '5b6177f8-9e01-492a-b7ff-6a635f52bfd7', 'addr' => 'Vetenskapens Gränd 11', 'zip' => '431 53', 'ort' => 'Mölndal' ],
        [ 'name' => 'Omtanken vårdcentral & BVC - Åby', 'id' => 'f8478196-a954-40a4-90d7-4b9fba689895', 'addr' => 'Katrinebergsgatan 1', 'zip' => '431 61', 'ort' => 'Mölndal' ],
        [ 'name' => 'MACC Partille mobil vårdenhet', 'id' => '4346d44b-e674-4138-8f88-0575b6d9fb6d', 'addr' => 'Gamla Kronvägen 36', 'zip' => '433 33', 'ort' => 'Partille' ],
        [ 'name' => 'MACC Landvetter mobil vårdenhet', 'id' => 'd1cb0de7-3cff-481c-8b9c-7dd4b6643a67', 'addr' => 'Brattåsvägen, Landvetter Centrum', 'zip' => '438 32', 'ort' => 'Landvetter' ],
        [ 'name' => 'MACC Kungälv', 'id' => '1bb45abb-b10b-4bd9-8111-f9162592d523', 'addr' => 'Västra Gatan 57', 'zip' => '442 31', 'ort' => 'Kungälv' ],
        [ 'name' => 'MACC Lerum mobil vårdenhet', 'id' => 'c52395a6-a8f5-4b03-bc8d-4469301615f3', 'addr' => 'Almekärrsvägen 1, Ica Servett', 'zip' => '443 39', 'ort' => 'Lerum' ],
        [ 'name' => 'MACC Ale mobil vårdenhet', 'id' => 'c4716c79-a2d7-4c84-a155-2ab7fc20744d', 'addr' => 'Ale Torg 7, Blomsterriket / Cederleüfs', 'zip' => '449 31', 'ort' => 'Nödinge' ],
        [ 'name' => 'MACC Kungsbacka mobil vårdenhet', 'id' => 'ddb2550d-39d2-40fc-84c3-11e3d4005a62', 'addr' => 'Lindens torg', 'zip' => '434 30', 'ort' => 'Kungsbacka' ],
        [ 'name' => 'MACC Alingsås mobil vårdenhet', 'id' => '6dd1e380-689b-444d-89d1-4debe8b5907d', 'addr' => 'Stora Torget', 'zip' => '441 30', 'ort' => 'Alingsås' ],
        [ 'name' => 'Allergikliniken i Alingsås', 'id' => 'ee671a9c-bafd-4d7d-92d2-b6ff9f04440c', 'addr' => 'Göteborgsvägen 14', 'zip' => '441 32', 'ort' => 'Alingsås' ],
        [ 'name' => 'Medpro Clinic Noltorp Alingsås Vårdcentral', 'id' => 'b47447ca-e568-4545-81e6-f72b84c1324f', 'addr' => 'Säterigatan 122', 'zip' => '441 55', 'ort' => 'Alingsås' ],
        [ 'name' => 'MACC Stenungsund mobil vårdenhet', 'id' => '2dcc2715-ec8f-4806-b5dd-49c2063edd48', 'addr' => 'Stenunge Allé 1', 'zip' => '444 30', 'ort' => 'Stenungsund' ],
        [ 'name' => 'MACC Tjörn mobil vårdenhet', 'id' => 'b17ec2e5-b6f6-499f-9da6-04324ab43f56', 'addr' => 'Kållekärr 50', 'zip' => '471 93', 'ort' => 'Kållekärr' ],
        [ 'name' => 'MACC Lilla Edet mobil vårdenhet', 'id' => 'b3b3b605-df20-446e-a6ea-a92d97ba8ba7', 'addr' => 'Göteborgsvägen 49', 'zip' => '463 30', 'ort' => 'Lilla Edet' ],
        [ 'name' => 'Medpro Clinic Lilla Edet', 'id' => '7afe91f1-869e-4f73-a9fb-77a39b231bfe', 'addr' => 'Järnvägsgatan 8', 'zip' => '463 30', 'ort' => 'Lilla Edet' ],
      ],

      'stockholm_inner' => [
        [ 'name' => 'Unilabs Serafen närlaboratorium', 'id' => '1d43a878-daea-438a-8263-794a95b68fc5', 'addr' => 'Hantverkargatan 2D', 'zip' => '112 21', 'ort' => 'Stockholm' ],
        [ 'name' => 'Unilabs S:t Erik närlaboratorium', 'id' => '5937e504-bb5b-4106-afb2-30db157e5fe7', 'addr' => 'Fleminggatan 24', 'zip' => '112 26', 'ort' => 'Stockholm' ],
        [ 'name' => 'Unilabs Surbrunn närlaboratorium', 'id' => 'abb949ca-e1a4-44d1-8ad5-90bf4f201fe3', 'addr' => 'Surbrunnsgatan 66', 'zip' => '113 27', 'ort' => 'Stockholm' ],
        [ 'name' => 'Unilabs Johannes Närlaboratorium', 'id' => 'e4373137-785b-4a7f-9576-61bcdb1d4eca', 'addr' => 'Döbelnsgatan 56', 'zip' => '113 52', 'ort' => 'Stockholm' ],
        [ 'name' => 'Unilabs Sabbatsbergs sjukhus närlaboratorium', 'id' => 'f940e6de-f49a-4991-bd36-fad00c006cc3', 'addr' => 'Olivecronas väg 5, Sabbatsbergs Sjukhus', 'zip' => '113 61', 'ort' => 'Stockholm' ],
        [ 'name' => 'SYNLAB Sabbatsberg', 'id' => '390e32bb-7b17-406b-9c9a-97685fc176ab', 'addr' => 'Olivecronas väg 1', 'zip' => '113 61', 'ort' => 'Stockholm' ],
        [ 'name' => 'Unilabs Engelbrekt närlaboratorium', 'id' => 'b8c3f6c0-c4bf-49d3-9af8-452aafd42108', 'addr' => 'Östermalmsgatan 47', 'zip' => '114 26', 'ort' => 'Stockholm' ],
        [ 'name' => 'SYNLAB Sophiahemmet', 'id' => '6d6ce192-fece-4e8a-8387-a3c5a4158625', 'addr' => 'Valhallavägen 91', 'zip' => '114 28', 'ort' => 'Stockholm' ],
        [ 'name' => 'SYNLAB Stureplan', 'id' => 'b7725132-57be-4e64-81e2-905242e4ac54', 'addr' => 'Riddargatan 1', 'zip' => '114 35', 'ort' => 'Stockholm' ],
        [ 'name' => 'Unilabs Grevgatan närlaboratorium', 'id' => '8a18be1d-3d5a-4172-934e-e4b1e38630d2', 'addr' => 'Grevgatan 34', 'zip' => '114 53', 'ort' => 'Stockholm' ],
        [ 'name' => 'Unilabs Gärdet närlaboratorium', 'id' => 'f2d264d8-4aef-47f1-85fd-62ab746b0f19', 'addr' => 'Sandhamnsgatan 4', 'zip' => '115 40', 'ort' => 'Stockholm' ],
        [ 'name' => 'Unilabs Liljeholmen närlaboratorium', 'id' => '3cbed9ef-78ce-4090-b735-25dc900ad73d', 'addr' => 'Liljeholmstorget 7, Plan 4', 'zip' => '117 63', 'ort' => 'Stockholm' ],
        [ 'name' => 'Unilabs Ringen närlaboratorium', 'id' => '7ccd6cd4-0985-4709-b4a8-5ffccaa5c8fb', 'addr' => 'Ringvägen 113', 'zip' => '118 60', 'ort' => 'Stockholm' ],
        [ 'name' => 'Unilabs Rosenlund närlaboratorium', 'id' => 'e67c1630-4624-4cfa-9f7a-4f5de1a50730', 'addr' => 'Tideliusgatan 12, Våning 2', 'zip' => '118 69', 'ort' => 'Stockholm' ],
      ],

      'stockholm_south' => [
        [ 'name' => 'Unilabs Älvsjö närlaboratorium', 'id' => '66860025-7af4-4cb0-834d-a95883fc0e9c', 'addr' => 'Solberga hagväg 1', 'zip' => '125 44', 'ort' => 'Älvsjö' ],
        [ 'name' => 'Unilabs Skärholmen närlaboratorium', 'id' => '569dc35d-c42c-4460-baf5-f1cfd5a2af46', 'addr' => 'Storholmsgatan 19', 'zip' => '127 48', 'ort' => 'Skärholmen' ],
        [ 'name' => 'SYNLAB Bagarmossen', 'id' => '80e9ac24-7092-45a0-88e5-aa3b9ee9f9c7', 'addr' => 'Lillåvägen 68', 'zip' => '128 45', 'ort' => 'Bagarmossen' ],
        [ 'name' => 'Unilabs Axelsberg närlaboratorium', 'id' => '32e8a59c-601f-4e29-b377-0f94b1433f7a', 'addr' => 'Axelsbergs Torg 2', 'zip' => '129 38', 'ort' => 'Hägersten' ],
        [ 'name' => 'SYNLAB Fruängen', 'id' => 'adc10588-3801-4032-87de-00410f3dfa21', 'addr' => 'Fruängsgången 2', 'zip' => '129 52', 'ort' => 'Hägersten' ],
      ],

      'stockholm_west' => [
        [ 'name' => 'SYNLAB Vällingby', 'id' => '0d762f88-d500-45af-9217-ed179de6db9f', 'addr' => 'Indalsbacken 2', 'zip' => '162 68', 'ort' => 'Vällingby' ],
        [ 'name' => 'Unilabs Vällingby närlaboratorium', 'id' => '7f99ae8f-aba3-4540-b348-c68964066c61', 'addr' => 'Indalsbacken 1', 'zip' => '162 68', 'ort' => 'Vällingby' ],
        [ 'name' => 'Unilabs Spånga närlaboratorium', 'id' => 'a053e387-b3f1-4476-86b3-1a979fd0668d', 'addr' => 'Sörgårdsvägen 10', 'zip' => '163 52', 'ort' => 'Spånga' ],
        [ 'name' => 'Unilabs Rinkeby närlaboratorium', 'id' => '0fcbd4bf-4204-4689-92b5-90a7588e748e', 'addr' => 'Skårbygränd 3', 'zip' => '163 72', 'ort' => 'Spånga' ],
        [ 'name' => 'Unilabs Järva närlaboratorium', 'id' => '9f986a57-0fcc-439d-9322-9ed301899dad', 'addr' => 'Rinkebysvängen 70A', 'zip' => '163 74', 'ort' => 'Spånga' ],
        [ 'name' => 'Unilabs Kista närlaboratorium', 'id' => '79f3a7b1-05a2-4181-9813-1a96c6f4c542', 'addr' => 'Kista Galleria Hus 3 (Kista Galleria)', 'zip' => '164 91', 'ort' => 'Kista' ],
        [ 'name' => 'Unilabs Hässelby närlaboratorium', 'id' => '5dc263ae-8e75-4815-bdf0-0be3e068fdb2', 'addr' => 'Hässelby torg 20', 'zip' => '165 55', 'ort' => 'Hässelby' ],
        [ 'name' => 'Unilabs Alvik närlaboratorium', 'id' => '21472876-6584-44df-8364-1286f58ee9b1', 'addr' => 'Tranebergsplan 1, Alviks vårdcentral', 'zip' => '167 44', 'ort' => 'Bromma' ],
        [ 'name' => 'Unilabs Brommaplan närlaboratorium', 'id' => 'a208b781-d874-4335-bbfa-dd16eb56cc70', 'addr' => 'Klädesvägen 14', 'zip' => '168 76', 'ort' => 'Bromma' ],
      ],

      'stockholm_county' => [
        [ 'name' => 'Unilabs Salem närlaboratorium', 'id' => 'a1dff3cf-7162-4c8a-a264-a84f633e81fd', 'addr' => 'Säbytorgsvägen 6', 'zip' => '144 30', 'ort' => 'Rönninge' ],
        [ 'name' => 'Unilabs Tumba närlaboratorium', 'id' => 'e8f6ff79-9031-4451-9bda-9809b63b3759', 'addr' => 'Samaritvägen 4', 'zip' => '147 41', 'ort' => 'Tumba' ],
        [ 'name' => 'Unilabs Köpmangatan närlaboratorium', 'id' => '71417e2f-3dae-492f-ab12-f90649a008f5', 'addr' => 'Köpmangatan 1, Plan 2', 'zip' => '151 71', 'ort' => 'Södertälje' ],
        [ 'name' => 'Unilabs Tallhöjden närlaboratorium', 'id' => '78ed1d76-cc90-4797-a3da-f6fdecc26a52', 'addr' => 'Tallhöjdsvägen 1', 'zip' => '152 41', 'ort' => 'Södertälje' ],
        [ 'name' => 'SYNLAB Huvudsta', 'id' => 'fada7f6f-c824-4812-8cd0-387bba8234c4', 'addr' => 'Storgatan 70', 'zip' => '171 52', 'ort' => 'Solna' ],
        [ 'name' => 'Unilabs Jakobsbergs Sjukhus närlaboratorium', 'id' => 'a0af8710-558b-4991-bf28-52b1e2b92bbb', 'addr' => 'Birgittavägen 4', 'zip' => '177 31', 'ort' => 'Järfälla' ],
        [ 'name' => 'SYNLAB Ekerö', 'id' => 'a1bf8213-03b1-4c6c-8674-83b94eaffcf9', 'addr' => 'Bryggavägen 8', 'zip' => '178 31', 'ort' => 'Ekerö' ],
        [ 'name' => 'SYNLAB Täby Centrum Doktorn', 'id' => '7e2864de-23fd-42b5-80d0-5bd347c985e9', 'addr' => 'Esplanaden 11', 'zip' => '183 34', 'ort' => 'Täby' ],
        [ 'name' => 'SYNLAB Edsberg', 'id' => '24e8f039-cb80-402f-a87a-9a70a59a7cb1', 'addr' => 'Edsbergs torg 1', 'zip' => '192 52', 'ort' => 'Sollentuna' ],
        [ 'name' => 'SYNLAB Märsta', 'id' => '78b54eaf-fffe-4285-8ae8-c607e3a8b4ef', 'addr' => 'Södergatan 19', 'zip' => '195 47', 'ort' => 'Märsta' ],
        [ 'name' => 'SYNLAB @ Hela FHV Norrtälje', 'id' => 'ad186d77-ed5a-445f-9b1b-209cf4271edc', 'addr' => 'Danskes Gränd 4', 'zip' => '761 30', 'ort' => 'Norrtälje' ],
      ],

      'malmo' => [
        [ 'name' => 'MACC Malmö Centrum', 'id' => '6022681f-7011-4d4d-a910-5e5080d2cd7e', 'addr' => 'Östra Tullgatan 6e', 'zip' => '211 28', 'ort' => 'Malmö' ],
        [ 'name' => 'MACC Malmö Jägersro', 'id' => '0be6f056-81c8-426c-8cc1-5541caf7a275', 'addr' => 'Derbyvägen 6E', 'zip' => '212 35', 'ort' => 'Malmö' ],
        [ 'name' => 'SYNLAB @ Scandinavian Gastro Clinic Malmö', 'id' => '7a44035c-af44-49e9-87fb-8719b78cd522', 'addr' => 'Hyllie Stationstorg 13, vån 4', 'zip' => '215 32', 'ort' => 'Malmö' ],
      ],

      'malmo_region' => [
        [ 'name' => 'MACC Lund', 'id' => 'fe0021cc-bf71-4408-b989-6f497acccbc3', 'addr' => 'Trollebergsvägen 5', 'zip' => '222 29', 'ort' => 'Lund' ],
        [ 'name' => 'MACC Trelleborg mobil vårdenhet', 'id' => 'b0850292-d4e6-4207-b207-8b672a91701a', 'addr' => 'Hedvägen 121, Beijer', 'zip' => '231 66', 'ort' => 'Trelleborg' ],
        [ 'name' => 'MACC Svedala mobil vårdenhet', 'id' => 'ccb06136-14ab-4723-b11b-2aacbcda1ae0', 'addr' => 'Norra Ellenborgsgatan 1', 'zip' => '233 51', 'ort' => 'Svedala' ],
        [ 'name' => 'MACC Lomma Hamntorget mobil vårdenhet', 'id' => '85174436-0a23-4386-9860-65e79a95f320', 'addr' => 'Hamntorget', 'zip' => '234 40', 'ort' => 'Lomma' ],
        [ 'name' => 'MACC Lomma mobil vårdenhet', 'id' => '1321faaa-0918-4d8e-a4ff-93195de9f629', 'addr' => 'Skolskeppsgatan 2, Lomma ICA Supermarket', 'zip' => '234 43', 'ort' => 'Lomma' ],
        [ 'name' => 'MACC Staffanstorp mobil vårdenhet', 'id' => '61d23e85-0e7a-4f4a-94cb-cf98c7f9f8dd', 'addr' => 'Klågerupsvägen 1', 'zip' => '245 44', 'ort' => 'Staffanstorp' ],
        [ 'name' => 'MACC Löddeköpinge mobil vårdenhet', 'id' => 'f8e2d53c-0086-4786-a3cd-2e34c828bfa6', 'addr' => 'Handelsvägen 1, Max Parkering', 'zip' => '246 42', 'ort' => 'Löddeköpinge' ],
        [ 'name' => 'MACC Eslöv mobil vårdenhet', 'id' => 'b7bec562-415f-4c33-9ccb-bc10dc58fb4c', 'addr' => 'Stora torg', 'zip' => '241 30', 'ort' => 'Eslöv' ],
        [ 'name' => 'Sannas Skönhetsvård', 'id' => '4df6e56e-140e-4bfe-a5c9-c5963f1785ad', 'addr' => 'Järnvägsgatan 1B', 'zip' => '274 34', 'ort' => 'Skurup' ],
        [ 'name' => 'MACC Skurup mobil vårdenhet', 'id' => '6a202778-3470-4726-9376-6d8745464267', 'addr' => 'Storgatan 1, Skurup torget', 'zip' => '274 34', 'ort' => 'Skurup' ],
        [ 'name' => 'MACC Sjöbo mobil vårdenhet', 'id' => '7bb1051c-40ef-4dff-b262-931ad874fb2c', 'addr' => 'Såggatan 2', 'zip' => '275 39', 'ort' => 'Sjöbo' ],
        [ 'name' => 'MACC Höör mobil vårdenhet', 'id' => '13e85c19-c1c1-4ffa-b3fa-61fef9c59144', 'addr' => 'Mejerigatan 2', 'zip' => '243 30', 'ort' => 'Höör' ],
        [ 'name' => 'MACC Hörby mobil vårdenhet', 'id' => '6794cd3f-90c6-45ec-887d-aa302b3a79b2', 'addr' => 'Gamla torg', 'zip' => '242 31', 'ort' => 'Hörby' ],
      ],

      'helsingborg' => [
        [ 'name' => 'Ångfärjans Skönhet', 'id' => '3a2f35ee-e093-4ccf-8c08-fe78ca971c4d', 'addr' => 'Kungsgatan 2', 'zip' => '252 21', 'ort' => 'Helsingborg' ],
        [ 'name' => 'MACC Helsingborg', 'id' => 'db973a39-057e-4cb4-b155-40d432866e92', 'addr' => 'Filbornavägen 105', 'zip' => '256 61', 'ort' => 'Helsingborg' ],
      ],

      'helsingborg_region' => [
        [ 'name' => 'MACC Landskrona mobil vårdenhet', 'id' => '1f5f8628-1ef8-4e35-a058-938ab5974456', 'addr' => 'Österleden 180, Burger King', 'zip' => '261 51', 'ort' => 'Landskrona' ],
        [ 'name' => 'MACC Ängelholm', 'id' => '4d857aec-cf89-4923-b6a0-fb6a0d79f68e', 'addr' => 'Stjernsvärds allé 59', 'zip' => '262 74', 'ort' => 'Ängelholm' ],
        [ 'name' => 'Nordic Vitality Clinic', 'id' => '18a5c272-953d-4eeb-b03b-cc4e80f53b82', 'addr' => 'Landshövdingevägen 9c', 'zip' => '265 52', 'ort' => 'Ängelholm' ],
        [ 'name' => 'MACC Höganäs mobil vårdenhet', 'id' => 'bb986f23-16e7-4c51-9d29-20f6df85c502', 'addr' => 'Kyrkplatsen', 'zip' => '263 31', 'ort' => 'Höganäs' ],
        [ 'name' => 'MACC Båstad mobil vårdenhet', 'id' => '85aad6fc-7b9c-4549-8e50-5a17994c49a7', 'addr' => 'Hjorts gata 18, Malens torg', 'zip' => '269 33', 'ort' => 'Båstad' ],
      ],

      'jonkoping' => [
        [ 'name' => 'SYNLAB @ Wetterhälsan A6, Jönköping', 'id' => '5d32f27e-ebda-410d-a28c-0bf320a7ea26', 'addr' => 'Batterigatan 9', 'zip' => '553 05', 'ort' => 'Jönköping' ],
        [ 'name' => 'SYNLAB @ Wetterhälsan Munksjöstaden, Jönköping', 'id' => 'fc696311-6ff2-4fdc-b954-520e151fc129', 'addr' => 'Barnarpsgatan 111', 'zip' => '553 33', 'ort' => 'Jönköping' ],
      ],

      'jonkoping_region' => [
        [ 'name' => 'SYNLAB @ Wetterhälsan Vaggeryd', 'id' => 'e85f9589-8f8d-4abd-89d8-1b92901fd6e3', 'addr' => 'Järnvägsgatan 3', 'zip' => '567 30', 'ort' => 'Vaggeryd' ],
        [ 'name' => 'SYNLAB @ Mitt Under Livet, Nässjö', 'id' => 'b246ea14-c4b1-4718-8ff4-58f440c7d2f2', 'addr' => 'Nygatan 3B', 'zip' => '571 31', 'ort' => 'Nässjö' ],
        [ 'name' => 'MACC Värnamo mobil vårdenhet', 'id' => 'af77b618-5894-4c37-9b96-69eb94b34743', 'addr' => 'Malmövägen 12, Hemmahallen', 'zip' => '331 42', 'ort' => 'Värnamo' ],
        [ 'name' => 'MACC Gislaved mobil vårdenhet', 'id' => '6d25dbad-0959-4606-b6e6-097ab2d135f2', 'addr' => 'Ljungvägen 27', 'zip' => '332 38', 'ort' => 'Gislaved' ],
      ],

      'boras' => [
        [ 'name' => 'MACC Borås', 'id' => 'b169007d-8ab6-4adf-b9d8-9d90b026a8e0', 'addr' => 'Allégatan 6', 'zip' => '503 32', 'ort' => 'Borås' ],
      ],

      'boras_region' => [
        [ 'name' => 'MACC Skene mobil vårdenhet', 'id' => 'b787688a-24d4-4ef5-832f-abca1bb8fb5e', 'addr' => 'Håvengatan 3D', 'zip' => '511 62', 'ort' => 'Skene' ],
        [ 'name' => 'MACC Ulricehamn mobil vårdenhet (ICA Tornet)', 'id' => 'ff191b4e-31fd-4dec-aa6b-1411a33ea766', 'addr' => 'Strandgatan 6, ICA tornet', 'zip' => '523 31', 'ort' => 'Ulricehamn' ],
      ],

      'eskilstuna' => [
        [ 'name' => 'Unilabs Eskilstuna provtagning', 'id' => '15eb454d-a255-451b-919f-235018fe1c07', 'addr' => 'Mälarsjukhuset', 'zip' => '631 88', 'ort' => 'Eskilstuna' ],
      ],

      'eskilstuna_region' => [
        [ 'name' => 'Unilabs Katrineholm provtagning', 'id' => 'efc93329-bbd6-4632-9222-cf2b20c7bace', 'addr' => 'Kullbergska sjukhuset', 'zip' => '641 22', 'ort' => 'Katrineholm' ],
        [ 'name' => 'Unilabs Nyköpings lasarett provtagning', 'id' => 'e81a36ad-d4ef-43c1-b67b-e287fcdc3e53', 'addr' => 'Nyköpings lasarett, Entré 1, Huvudentrén, målpunkt B, plan 0', 'zip' => '611 85', 'ort' => 'Nyköping' ],
      ],

      'uppsala' => [
        [ 'name' => 'SYNLAB Uppsala', 'id' => '47a12dec-979f-4aed-9da7-cf7443e50423', 'addr' => 'Kungsgatan 43', 'zip' => '753 21', 'ort' => 'Uppsala' ],
      ],

      'orebro' => [
        [ 'name' => 'MACC Örebro', 'id' => '21982228-010b-47a7-aec4-37bcbd74c610', 'addr' => 'Slottsgatan 17A, Actic Örebro Slottsgatan', 'zip' => '703 61', 'ort' => 'Örebro' ],
      ],

      'linkoping' => [
        [ 'name' => 'SYNLAB @ Cordinator, Linköping', 'id' => 'f29e78a1-37f5-4304-bb3b-ed0071f2f9ac', 'addr' => 'Brigadgatan 26', 'zip' => '587 58', 'ort' => 'Linköping' ],
      ],

      'norrkoping' => [
        [ 'name' => 'SYNLAB @ Cordinator, Norrköping', 'id' => '7f44892d-5afd-42dc-9bfc-906902243ac6', 'addr' => 'Södra Promenaden 32', 'zip' => '603 53', 'ort' => 'Norrköping' ],
      ],

      'kiruna' => [
        [ 'name' => 'Kirunahälsan', 'id' => 'b1188db5-4f62-431e-8c42-188f8a7504cd', 'addr' => 'Kaserngatan 6', 'zip' => '981 47', 'ort' => 'Kiruna' ],
      ],

      'vasteras' => [
        [ 'name' => 'Kopparhälsan', 'id' => '2e9b8e24-9fd4-42d0-8148-c2640a37e802', 'addr' => 'Metallverksgatan 21', 'zip' => '721 30', 'ort' => 'Västerås' ],
        [ 'name' => 'Mottagning Bergmästaren Västerås', 'id' => 'cbdb913b-f150-4e87-afa7-8159259f4840', 'addr' => 'Flottiljgatan 61', 'zip' => '721 31', 'ort' => 'Västerås' ],
      ],

      'gavle' => [
        [ 'name' => 'Gävle Läkarmottagning', 'id' => 'cbe27124-594e-4fb3-8a46-4f57a2f73f7d', 'addr' => 'Holmparken 1', 'zip' => '803 10', 'ort' => 'Gävle' ],
      ],

      'umea' => [
        [ 'name' => 'Norrlands Hälsa', 'id' => '315854ab-5ad4-4ced-92e8-63d722fe79ea', 'addr' => 'Västra Kyrkogatan 14B', 'zip' => '903 29', 'ort' => 'Umeå' ],
        [ 'name' => 'SYNLAB @ Norrländsk Sjukvård', 'id' => 'e2483ceb-e66e-494e-ae41-35a2a08c6769', 'addr' => 'Skiljevägen 42', 'zip' => '904 26', 'ort' => 'Umeå' ],
      ],

      'sodertalje' => [
        [ 'name' => 'Unilabs Köpmangatan närlaboratorium', 'id' => '71417e2f-3dae-492f-ab12-f90649a008f5', 'addr' => 'Köpmangatan 1, Plan 2', 'zip' => '151 71', 'ort' => 'Södertälje' ],
        [ 'name' => 'Unilabs Tallhöjden närlaboratorium', 'id' => '78ed1d76-cc90-4797-a3da-f6fdecc26a52', 'addr' => 'Tallhöjdsvägen 1', 'zip' => '152 41', 'ort' => 'Södertälje' ],
      ],

      'kalmar' => [
        [ 'name' => 'MACC Kalmar', 'id' => '4d93b477-764f-4bab-bb7d-d2d711b9e508', 'addr' => 'Lorensbergsleden 3, Stronger Performance Gym', 'zip' => '392 39', 'ort' => 'Kalmar' ],
        [ 'name' => 'Boxen Västervik', 'id' => '69477d07-381f-40ec-8c72-8bda6a9fbf82', 'addr' => 'Lysingsvägen 18', 'zip' => '593 93', 'ort' => 'Västervik' ],
      ],

      'karlstad' => [
        [ 'name' => 'MACC Karlstad - Actic City', 'id' => '0b1db362-2e53-4322-ab59-22b0000bc61f', 'addr' => 'Actic Karlstad City, Norra Strandgatan 17', 'zip' => '652 24', 'ort' => 'Karlstad' ],
      ],

      'lulea' => [
        [ 'name' => 'byKrona Luleå', 'id' => 'dbdf6699-839e-40ce-92a4-0496556eb48e', 'addr' => 'Storgatan 48', 'zip' => '972 31', 'ort' => 'Luleå' ],
        [ 'name' => 'Avonova Piteå', 'id' => '50af9f7c-1401-4e56-9eb4-b80baf3c12bb', 'addr' => 'Aronsgatan 5', 'zip' => '941 41', 'ort' => 'Piteå' ],
      ],

      'ostersund' => [
        [ 'name' => 'Veronicare', 'id' => 'c16df300-140f-4f03-98e7-e15fae4a6530', 'addr' => 'Fyrvallavägen 2', 'zip' => '831 39', 'ort' => 'Östersund' ],
        [ 'name' => 'Strömsundshälsan', 'id' => 'da19b656-d1fb-4679-afff-8242862151da', 'addr' => 'Ramselevägen 10', 'zip' => '833 35', 'ort' => 'Strömsund' ],
      ],

      'sundsvall' => [
        [ 'name' => 'Procare i Sundsvall', 'id' => '806aab51-bbc8-4723-869c-9d18298cea01', 'addr' => 'Hagavägen 20', 'zip' => '856 41', 'ort' => 'Sundsvall' ],
        [ 'name' => 'Specialistläkarhuset', 'id' => '33cf481a-7926-4c7d-9a98-87b0eae6d84b', 'addr' => 'Institutvägen 2', 'zip' => '856 43', 'ort' => 'Sundsvall' ],
        [ 'name' => 'Klinik Wall', 'id' => 'c9899e67-3ec3-41cb-97c5-323efb1e49b6', 'addr' => 'Länkvägen 5', 'zip' => '881 33', 'ort' => 'Sollefteå' ],
      ],

      'skelleftea' => [
        [ 'name' => 'byKrona Skellefteå', 'id' => '720db167-c25a-44b0-a89e-f7ef5f3f17d6', 'addr' => 'Trädgårdsgatan 19', 'zip' => '931 29', 'ort' => 'Skellefteå' ],
        [ 'name' => 'Specialistvård i Norr', 'id' => 'c36c862c-3fb4-4411-abb0-3939b9616f1c', 'addr' => 'Stationsgatan 13C', 'zip' => '931 31', 'ort' => 'Skellefteå' ],
        [ 'name' => 'SYNLAB @ Care of Nord', 'id' => 'efd5bd21-75b1-4b01-b52f-e92ca6523c99', 'addr' => 'Nygatan 69', 'zip' => '931 34', 'ort' => 'Skellefteå' ],
      ],

      'dalarna' => [
        [ 'name' => 'Mottagning Bergmästaren Falun', 'id' => 'e4bd43c3-f61c-40aa-ab9d-18e597f52fa9', 'addr' => 'Kaserngården 4', 'zip' => '791 40', 'ort' => 'Falun' ],
        [ 'name' => 'SYNLAB @ Dala Vård & Vaccin', 'id' => 'a1349f14-9f07-497f-a321-dd8c965fe2d9', 'addr' => 'Sveagatan 5', 'zip' => '784 33', 'ort' => 'Borlänge' ],
      ],

      'vaxjo' => [
        [ 'name' => 'VaccinF', 'id' => '0ed2cf7b-7849-483d-afda-3842e928ea0e', 'addr' => 'Ingelstadsvägen 33', 'zip' => '352 34', 'ort' => 'Växjö' ],
        [ 'name' => 'SYNLAB @ Testcentrum, Växjö', 'id' => '49fa67e0-6d03-426b-b985-660f6e92372f', 'addr' => 'Storgatan 56', 'zip' => '352 36', 'ort' => 'Växjö' ],
      ],

      'karlskrona' => [
        [ 'name' => 'Vhila Hälsoklinik', 'id' => '93618b6b-8054-4b31-a0d0-b0a1f73884f2', 'addr' => 'Kronotorpsvägen 1a', 'zip' => '371 61', 'ort' => 'Lyckeby' ],
      ],

      'halmstad' => [
        [ 'name' => 'MACC Halmstad', 'id' => 'b7c8c363-6570-4855-9fa1-6ededc69a17b', 'addr' => 'Karlsbergsvägen 2A, Actic Simhallsbadet', 'zip' => '302 32', 'ort' => 'Halmstad' ],
      ],

      'kristianstad' => [
        [ 'name' => 'MedProv', 'id' => '3bc73820-a576-47c3-ace4-de4d93d71138', 'addr' => 'Östra Storgatan 45', 'zip' => '291 31', 'ort' => 'Kristianstad' ],
        [ 'name' => 'MACC Kristianstad mobil vårdenhet', 'id' => '34779998-689d-480e-b4b0-12c60fde3d55', 'addr' => 'Snapphanevägen, Bilcentrum', 'zip' => '291 54', 'ort' => 'Kristianstad' ],
        [ 'name' => 'MACC Hässleholm mobil vårdenhet', 'id' => 'fe749882-976f-4f90-b59c-847a448b473b', 'addr' => 'Frykholmsgatan 13, Stortorget', 'zip' => '281 30', 'ort' => 'Hässleholm' ],
        [ 'name' => 'MACC Osby mobil vårdenhet', 'id' => '51b8a960-0462-4140-9717-bf24a7ba0d04', 'addr' => 'Teodor Kvants väg 2, X-tra Coop P-plats', 'zip' => '283 44', 'ort' => 'Osby' ],
        [ 'name' => 'MACC Ystad mobil vårdenhet', 'id' => 'e2c91a57-6ca8-4896-a3f8-3333c762a68f', 'addr' => 'Kristianstadsvägen 38, OKQ8', 'zip' => '271 33', 'ort' => 'Ystad' ],
        [ 'name' => 'MACC Simrishamn mobil vårdenhet', 'id' => 'd38d4c25-f214-4c38-b548-0cf7682d5410', 'addr' => 'Fabriksgatan 21, Cirkel K P-plats', 'zip' => '272 36', 'ort' => 'Simrishamn' ],
        [ 'name' => 'MACC Tomelilla mobil vårdenhet', 'id' => '945c450c-81cc-4b6b-99ee-8b385a0c2b9b', 'addr' => 'Malmövägen 12', 'zip' => '273 34', 'ort' => 'Tomelilla' ],
      ],

      'skovde' => [
        [ 'name' => 'Optihealth Skövde', 'id' => 'fba8723b-29f6-4547-aea8-7f1191522cdf', 'addr' => 'Rådhusgatan 6', 'zip' => '541 30', 'ort' => 'Skövde' ],
        [ 'name' => 'Unilabs Lidköping provtagning', 'id' => '63d29af3-5a5e-4157-9c75-542042351f8b', 'addr' => 'Mellbygatan 11', 'zip' => '531 85', 'ort' => 'Lidköping' ],
        [ 'name' => 'SYNLAB @ Livsstilscentralen AB, Falköping', 'id' => '0d04695b-b816-42dc-9476-e535a986d204', 'addr' => 'Bryngelsgatan 2B', 'zip' => '521 47', 'ort' => 'Falköping' ],
        [ 'name' => 'Optihealth Hjo', 'id' => 'df3fd536-207c-4ad3-8532-d8956b8fe0ce', 'addr' => 'Hamngatan 18', 'zip' => '544 30', 'ort' => 'Hjo' ],
      ],

      'uddevalla' => [
        [ 'name' => 'MACC Uddevalla', 'id' => '2ffd156d-c24b-4de7-986d-db0e9d71fe75', 'addr' => 'Norra Drottninggatan 1', 'zip' => '451 30', 'ort' => 'Uddevalla' ],
        [ 'name' => 'MACC Trollhättan mobil vårdenhet', 'id' => 'b2ae6ac0-20f5-4433-8550-9d0d80bedd2c', 'addr' => 'Drottningtorget / Framgången (vid Högskolan)', 'zip' => '461 30', 'ort' => 'Trollhättan' ],
        [ 'name' => 'Medpro Clinic Stavre Vårdcentral', 'id' => '1c361155-8430-4d47-a706-a89126a2800b', 'addr' => 'Slättbergsvägen 56', 'zip' => '461 40', 'ort' => 'Trollhättan' ],
        [ 'name' => 'Medpro Torpa Vårdcentral', 'id' => '88e61acc-ab79-4551-9019-3f7f14ed029d', 'addr' => 'Torpavägen 23, Torpa', 'zip' => '462 36', 'ort' => 'Vänersborg' ],
        [ 'name' => 'MACC Vänersborg mobil vårdenhet', 'id' => '5868aa16-630e-4aa2-b949-b0b3097a5e5c', 'addr' => 'Nabbensbergsvägen 2, Quality Hotel', 'zip' => '462 40', 'ort' => 'Vänersborg' ],
        [ 'name' => 'Medpro Clinic Åmål Vårdcentral', 'id' => 'd7a9c5d1-74ae-4c04-875d-af590c07bb80', 'addr' => 'Södra Långgatan 3B', 'zip' => '662 30', 'ort' => 'Åmål' ],
        [ 'name' => 'MACC Lysekil mobil vårdenhet', 'id' => '929c6dca-379d-42a1-8a3d-cfdb38975c41', 'addr' => 'Ekgatan 1', 'zip' => '453 37', 'ort' => 'Lysekil' ],
        [ 'name' => 'MACC Munkedal mobil vårdenhet', 'id' => 'deec49c1-75b9-4bb8-82f8-e0ba05d50892', 'addr' => 'Centrumvägen 4B, Centrumtorget', 'zip' => '455 30', 'ort' => 'Munkedal' ],
        [ 'name' => 'MACC Tanum mobil vårdenhet', 'id' => 'a9d3ed7f-089d-4c0d-b277-f6ad732b74aa', 'addr' => 'Tanum Shoppingcenter', 'zip' => '457 32', 'ort' => 'Tanumshede' ],
        [ 'name' => 'MACC Smögen mobil vårdenhet', 'id' => '4d0d2825-37fb-4f10-9c98-013577e7ad10', 'addr' => 'Hasselösundsvägen 1 D, ICA Ankaret', 'zip' => '450 43', 'ort' => 'Smögen' ],
        [ 'name' => 'Medpro Clinic Brålanda Vårdcentral', 'id' => '6fef5dda-57c3-4b89-aba6-ce0905716473', 'addr' => 'Törnrosgatan 14', 'zip' => '464 61', 'ort' => 'Brålanda' ],
        [ 'name' => 'MACC Orust mobil vårdenhet', 'id' => '0da26efe-e32e-4505-b3d6-0a68c93a3996', 'addr' => 'GÖKSÄTER 365', 'zip' => '473 96', 'ort' => 'Henån' ],
      ],
    ];
}

/** Regler för automatisk placering av nya kliniker. 'orts' = stadsnamn, 'zip3' = tre första siffrorna i postnumret. */
function niptonline_clinic_set_rules() {
    return [
      'goteborg' => [ 'orts' => [ 'Göteborg', 'Torslanda' ] ],
      'goteborg_region' => [ 'orts' => [ 'Alingsås', 'Kungsbacka', 'Kungälv', 'Kållekärr', 'Landvetter', 'Lerum', 'Lilla Edet', 'Mölndal', 'Nödinge', 'Partille', 'Stenungsund' ] ],
      'stockholm_inner' => [ 'zip3' => [ '112', '113', '114', '115', '117', '118' ] ],
      'stockholm_south' => [ 'zip3' => [ '125', '127', '128', '129' ] ],
      'stockholm_west' => [ 'zip3' => [ '162', '163', '164', '165', '167', '168' ] ],
      'stockholm_county' => [ 'orts' => [ 'Ekerö', 'Järfälla', 'Märsta', 'Norrtälje', 'Rönninge', 'Sollentuna', 'Solna', 'Södertälje', 'Tumba', 'Täby', 'Åkersberga' ] ],
      'malmo' => [ 'orts' => [ 'Malmö' ] ],
      'malmo_region' => [ 'orts' => [ 'Eslöv', 'Hörby', 'Höör', 'Lomma', 'Lund', 'Löddeköpinge', 'Sjöbo', 'Skurup', 'Staffanstorp', 'Svedala', 'Trelleborg' ] ],
      'helsingborg' => [ 'orts' => [ 'Helsingborg' ] ],
      'helsingborg_region' => [ 'orts' => [ 'Bjuv', 'Båstad', 'Höganäs', 'Landskrona', 'Svalöv', 'Ängelholm' ] ],
      'jonkoping' => [ 'orts' => [ 'Jönköping' ] ],
      'jonkoping_region' => [ 'orts' => [ 'Gislaved', 'Nässjö', 'Vaggeryd', 'Värnamo' ] ],
      'boras' => [ 'orts' => [ 'Borås' ] ],
      'boras_region' => [ 'orts' => [ 'Skene', 'Ulricehamn' ] ],
      'eskilstuna' => [ 'orts' => [ 'Eskilstuna' ] ],
      'eskilstuna_region' => [ 'orts' => [ 'Katrineholm', 'Nyköping' ] ],
      'uppsala' => [ 'orts' => [ 'Uppsala' ] ],
      'orebro' => [ 'orts' => [ 'Örebro' ] ],
      'linkoping' => [ 'orts' => [ 'Linköping' ] ],
      'norrkoping' => [ 'orts' => [ 'Norrköping' ] ],
      'kiruna' => [ 'orts' => [ 'Kiruna' ] ],
      'vasteras' => [ 'orts' => [ 'Västerås' ] ],
      'gavle' => [ 'orts' => [ 'Gävle' ] ],
      'umea' => [ 'orts' => [ 'Umeå' ] ],
      'sodertalje' => [ 'orts' => [ 'Södertälje' ] ],
      'kalmar' => [ 'orts' => [ 'Kalmar', 'Västervik' ] ],
      'karlstad' => [ 'orts' => [ 'Karlstad' ] ],
      'lulea' => [ 'orts' => [ 'Luleå', 'Piteå' ] ],
      'ostersund' => [ 'orts' => [ 'Strömsund', 'Östersund' ] ],
      'sundsvall' => [ 'orts' => [ 'Sollefteå', 'Sundsvall' ] ],
      'skelleftea' => [ 'orts' => [ 'Skellefteå' ] ],
      'dalarna' => [ 'orts' => [ 'Borlänge', 'Falun' ] ],
      'vaxjo' => [ 'orts' => [ 'Växjö' ] ],
      'karlskrona' => [ 'orts' => [ 'Karlskrona', 'Lyckeby' ] ],
      'halmstad' => [ 'orts' => [ 'Halmstad' ] ],
      'kristianstad' => [ 'orts' => [ 'Bjärnum', 'Hässleholm', 'Kristianstad', 'Osby', 'Simrishamn', 'Tomelilla', 'Ystad' ] ],
      'skovde' => [ 'orts' => [ 'Falköping', 'Hjo', 'Lidköping', 'Skövde' ] ],
      'uddevalla' => [ 'orts' => [ 'Brålanda', 'Henån', 'Lysekil', 'Munkedal', 'Smögen', 'Tanumshede', 'Trollhättan', 'Uddevalla', 'Vänersborg', 'Åmål' ] ],
    ];
}

/** Vilken lokal sida ett set visas på (för mejlrapporten). */
function niptonline_clinic_set_pages() {
    return [
        'goteborg' => '/nipt-goteborg/', 'goteborg_region' => '/nipt-goteborg/',
        'stockholm_inner' => '/nipt-stockholm/', 'stockholm_south' => '/nipt-stockholm/',
        'stockholm_west' => '/nipt-stockholm/', 'stockholm_county' => '/nipt-stockholm/',
        'malmo' => '/nipt-malmo/', 'malmo_region' => '/nipt-malmo/',
        'helsingborg' => '/nipt-helsingborg/', 'helsingborg_region' => '/nipt-helsingborg/',
        'jonkoping' => '/nipt-jonkoping/', 'jonkoping_region' => '/nipt-jonkoping/',
        'boras' => '/nipt-boras/', 'boras_region' => '/nipt-boras/',
        'eskilstuna' => '/nipt-eskilstuna/', 'eskilstuna_region' => '/nipt-eskilstuna/',
        'uppsala' => '/nipt-uppsala/', 'orebro' => '/nipt-orebro/', 'linkoping' => '/nipt-linkoping/', 'norrkoping' => '/nipt-norrkoping/', 'kiruna' => '/nipt-kiruna/',
        'vasteras' => '/nipt-vasteras/', 'gavle' => '/nipt-gavle/', 'umea' => '/nipt-umea/',
        'sodertalje' => '/nipt-sodertalje/', 'kalmar' => '/nipt-kalmar/', 'karlstad' => '/nipt-karlstad/',
        'lulea' => '/nipt-lulea/', 'ostersund' => '/nipt-ostersund/', 'sundsvall' => '/nipt-sundsvall/',
        'skelleftea' => '/nipt-skelleftea/', 'dalarna' => '/nipt-falun/', 'vaxjo' => '/nipt-vaxjo/',
        'karlskrona' => '/nipt-karlskrona/', 'halmstad' => '/nipt-halmstad/',
        'kristianstad' => '/nipt-kristianstad/', 'skovde' => '/nipt-skovde/', 'uddevalla' => '/nipt-uddevalla/',
    ];
}

function niptonline_provio_option_name() {
    return defined( 'NIPT_PROVIO_OPTION' ) ? NIPT_PROVIO_OPTION : 'niptonline_provio_data';
}

/** Nollställer cachen (efter synk, och i tester). */
function niptonline_clinics_cache_reset() {
    $GLOBALS['niptonline_clinics_cache'] = [];
}

/**
 * Kliniker som medvetet inte visas (2026-11-15, beslut av ägaren: konkurrent).
 *
 * Göteborgskliniken (Göteborg Hälsoklinik AB) är dessutom den enda platsen i Provio med tjänsten
 * "Näsprov" och saknar koordinater, vilket gav en flytande pin i kartan. Kartan döljer den med
 * data-services-exclude (NIPT_MAP_EXCLUDE_SERVICE nedan); här döljs den i våra egna listor,
 * räknare och schema. Nattsynken varnar om filtret slutar fungera (se niptonline_provio_filter_check).
 */
const NIPT_MAP_EXCLUDE_SERVICE = 'Näsprov';
function niptonline_clinic_blocked_ids() {
    return [ '1350e31e-e5f3-4889-8611-b1c4788b2721' => 'Göteborgskliniken (Göteborg Hälsoklinik AB)' ];
}

/** Klinik som ännu inte öppnat visas inte i listorna (däremot på kartan, som "öppnar den …"). Spärrade kliniker visas aldrig. */
function niptonline_clinic_visible( $c ) {
    if ( isset( $c['id'] ) && isset( niptonline_clinic_blocked_ids()[ $c['id'] ] ) ) return false;
    return ( $c['status'] ?? 'active' ) !== 'in_progress';
}

/** Senast synkade data från Provio: id => post. Tom array = ingen/avstängd live-data (då gäller reservlistan). */
function niptonline_clinics_live() {
    $cache = &$GLOBALS['niptonline_clinics_cache'];
    if ( isset( $cache['live'] ) ) return $cache['live'];
    $live = [];
    if ( get_option( 'niptonline_clinics_source', 'live' ) !== 'static' ) {
        $d = get_option( niptonline_provio_option_name(), [] );
        if ( is_array( $d ) && ! empty( $d['map'] ) && is_array( $d['map'] ) ) $live = $d['map'];
    }
    return $cache['live'] = $live;
}

/** Vilka set en klinik hör till enligt reglerna. */
function niptonline_clinic_match_sets( $c, $rules ) {
    $zip3 = substr( preg_replace( '/\D/', '', (string) ( $c['zip'] ?? '' ) ), 0, 3 );
    $out  = [];
    foreach ( $rules as $key => $ru ) {
        if ( isset( $ru['zip3'] ) ) {
            if ( $zip3 !== '' && in_array( $zip3, $ru['zip3'], true ) ) $out[] = $key;
        } elseif ( in_array( $c['ort'] ?? '', $ru['orts'] ?? [], true ) ) {
            $out[] = $key;
        }
    }
    return $out;
}

/** Alla set: key => lista av kliniker. */
function niptonline_clinics_sets() {
    $cache = &$GLOBALS['niptonline_clinics_cache'];
    if ( isset( $cache['sets'] ) ) return $cache['sets'];

    $static = niptonline_clinic_sets_static();
    $live   = niptonline_clinics_live();
    if ( ! $live ) return $cache['sets'] = $static;

    $rules  = niptonline_clinic_set_rules();
    $sets   = [];
    $placed = [];
    // 1) Fast placering: samma kliniker som förut, men med färska uppgifter. Borttagna försvinner.
    foreach ( $static as $key => $list ) {
        $sets[ $key ] = [];
        foreach ( $list as $c ) {
            if ( ! isset( $live[ $c['id'] ] ) ) continue;
            $placed[ $c['id'] ] = true;
            if ( niptonline_clinic_visible( $live[ $c['id'] ] ) ) $sets[ $key ][] = $live[ $c['id'] ];
        }
    }
    // 2) Nya kliniker: placeras via reglerna, sist i respektive set.
    foreach ( $live as $id => $c ) {
        if ( isset( $placed[ $id ] ) || ! niptonline_clinic_visible( $c ) ) continue;
        foreach ( niptonline_clinic_match_sets( $c, $rules ) as $key ) {
            if ( isset( $sets[ $key ] ) ) $sets[ $key ][] = $c;
        }
    }
    return $cache['sets'] = $sets;
}

/**
 * Kliniker för ett set, eller '*' = alla (id => post; används för djuplänkar och statistik).
 */
function niptonline_clinics( $key ) {
    if ( $key === '*' ) {
        $live = niptonline_clinics_live();
        if ( $live ) return $live;
        $all = [];
        foreach ( niptonline_clinic_sets_static() as $set ) {
            foreach ( $set as $c ) { if ( ! empty( $c['id'] ) ) $all[ $c['id'] ] = $c; }
        }
        return $all;
    }
    $sets = niptonline_clinics_sets();
    return $sets[ $key ] ?? [];
}

/** Synliga kliniker i API:t som inte hamnat på någon ortssida (syns bara i kartan). */
function niptonline_clinics_unassigned() {
    $in_sets = [];
    foreach ( niptonline_clinics_sets() as $list ) {
        foreach ( $list as $c ) $in_sets[ $c['id'] ] = true;
    }
    $out = [];
    foreach ( niptonline_clinics( '*' ) as $id => $c ) {
        if ( niptonline_clinic_visible( $c ) && ! isset( $in_sets[ $id ] ) ) $out[ $id ] = $c;
    }
    return $out;
}

/* ---------- Räknare till texterna ---------- */

/** Antal unika kliniker i en eller flera set, ev. filtrerat på ort. */
function niptonline_clinic_count( array $keys, $ort = null ) {
    $ids = [];
    foreach ( $keys as $k ) {
        foreach ( niptonline_clinics( $k ) as $c ) {
            if ( $ort !== null && ( $c['ort'] ?? '' ) !== $ort ) continue;
            $ids[ $c['id'] ] = true;
        }
    }
    return count( $ids );
}

/** Antal synliga kliniker totalt. */
function niptonline_clinic_total() {
    $n = 0;
    foreach ( niptonline_clinics( '*' ) as $c ) { if ( niptonline_clinic_visible( $c ) ) $n++; }
    return $n;
}

/** Antal olika orter totalt. */
function niptonline_ort_total() {
    $o = [];
    foreach ( niptonline_clinics( '*' ) as $c ) { if ( niptonline_clinic_visible( $c ) && ! empty( $c['ort'] ) ) $o[ $c['ort'] ] = true; }
    return count( $o );
}

/** Antal i ett län (live-data), annars summan av reservsetten. */
function niptonline_county_count( $county, array $fallback_keys ) {
    $live = niptonline_clinics_live();
    if ( ! $live ) return niptonline_clinic_count( $fallback_keys );
    $n = 0;
    foreach ( $live as $c ) { if ( niptonline_clinic_visible( $c ) && ( $c['county'] ?? '' ) === $county ) $n++; }
    return $n;
}

/** "Över N" som alltid är sant: nästa tiotal under antalet (150 klinikers -> "över 140", 151 -> "över 150"). */
function niptonline_over( $n ) {
    return max( 0, (int) ( floor( ( max( 1, (int) $n ) - 1 ) / 10 ) * 10 ) );
}
function niptonline_n_total() { return niptonline_over( niptonline_clinic_total() ); }
function niptonline_n_orter() { return niptonline_over( niptonline_ort_total() ); }

/** Antal som ord för små tal ("sju", "tolv"), annars siffror. $cap = versal inledning (för rubriker). */
function niptonline_count_word( $n, $cap = false ) {
    $w = [ 1 => 'ett', 2 => 'två', 3 => 'tre', 4 => 'fyra', 5 => 'fem', 6 => 'sex', 7 => 'sju', 8 => 'åtta', 9 => 'nio', 10 => 'tio', 11 => 'elva', 12 => 'tolv' ];
    $n = (int) $n;
    $s = $w[ $n ] ?? (string) $n;
    return $cap ? mb_strtoupper( mb_substr( $s, 0, 1 ) ) . mb_substr( $s, 1 ) : $s;
}
/** Samma, men räknar kliniker i givna set. */
function niptonline_count_word_of( array $keys, $cap = false ) {
    return niptonline_count_word( niptonline_clinic_count( $keys ), $cap );
}

/** "1 provtagningsställe" / "28 provtagningsställen". */
function niptonline_places_text( $n ) {
    return (int) $n . ( (int) $n === 1 ? ' provtagningsställe' : ' provtagningsställen' );
}
