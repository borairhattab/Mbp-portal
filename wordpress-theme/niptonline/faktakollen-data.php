<?php
/**
 * Faktakollen – strukturerad innehållsdata för de 20 syndrom-sidorna.
 * Läses av niptonline_render_faktakollen_syndrom() i functions.php.
 * Innehåll: faktakollen-del1-syndrom.md (medicinskt granskat 2026-09-12).
 */

function niptonline_faktakollen_disclaimer_html() {
	return '<div class="fkl-disclaimer">
		<p class="fkl-disclaimer-h">NIPT är ett screeningtest – inte en diagnos.</p>
		<p>NIPT beräknar sannolikheten för ett tillstånd genom att analysera arvsmassa från moderkakan i den gravidas blod. De allra flesta får ett lågriskbesked.</p>
		<p>Ett <strong>avvikande resultat betyder inte att fostret har tillståndet.</strong> Det behöver alltid bekräftas med ett diagnostiskt prov – moderkaksprov (CVS) eller fostervattenprov (amniocentes) – innan några slutsatser dras.</p>
		<p>Vid ett avvikande resultat blir du kontaktad av din ansvariga läkare via ett digitalt videomöte, som guidar dig vidare till nästa steg – vanligtvis genetisk vägledning och kompletterande provtagning. Screening för mikrodeletioner är mindre väl beprövad än screening för trisomi 21, 18 och 13, med fler falska larm – bekräftande prov är därför särskilt viktigt där.</p>
	</div>';
}

function niptonline_faktakollen_syndrom_data() {
	return array(

		'downs-syndrom-trisomi-21' => array(
			'group' => 'Vanliga trisomier',
			'title' => 'Trisomi 21 – Downs syndrom',
			'image' => 'downs-syndrom-trisomi-21.jpg',
			'sections' => array(
				'Vad är det?' => 'Downs syndrom innebär att det finns en extra kopia av kromosom 21 i kroppens celler, alltså tre i stället för två. Det är den vanligaste kromosomavvikelsen bland nyfödda och den vanligaste genetiska orsaken till att barn behöver extra stöd med inlärning och utveckling.',
				'Hur vanligt är det?' => 'Ungefär 1 av 500–1 000 nyfödda barn. Sannolikheten ökar med den gravidas ålder, men barn med Downs syndrom föds i alla åldersgrupper.',
				'Vanliga kännetecken' => 'Nedsatt muskelspänning som nyfödd, vissa gemensamma ansiktsdrag och en lindrig till måttlig intellektuell funktionsnedsättning – det innebär svårigheter med bland annat inlärning och problemlösning. Ungefär hälften föds med ett hjärtfel som ofta går att operera. Det finns en ökad risk för bland annat hör- och synnedsättning, sköldkörtelrubbning och problem med mag-tarmkanalen. Hur mycket stöd en person behöver varierar mycket från individ till individ.',
				'Att leva med Downs syndrom' => 'De flesta lär sig gå, prata, läsa och skriva, går i skolan med stöd och kan som vuxna arbeta, ha relationer och ett eget boende med anpassat stöd. Medellivslängden är i dag omkring 60 år. Tidiga insatser – habilitering, logopedi, sjukgymnastik – har stor betydelse.',
				'Vad ett NIPT-resultat betyder' => 'NIPT hittar de allra flesta graviditeter med trisomi 21 (över 99 %). Ett avvikande besked ska ändå alltid bekräftas med moderkaksprov eller fostervattenprov. Se faktarutan.',
				'Stöd och mer information' => 'Svenska Downföreningen, 1177, regionens fostermedicinska enhet och genetisk vägledning.',
			),
		),

		'edwards-syndrom-trisomi-18' => array(
			'group' => 'Vanliga trisomier',
			'title' => 'Trisomi 18 – Edwards syndrom',
			'image' => 'edwards-syndrom-trisomi-18.jpg',
			'sections' => array(
				'Vad är det?' => 'En extra kopia av kromosom 18. Det påverkar många av kroppens organ redan under fosterlivet och är ett allvarligt tillstånd.',
				'Hur vanligt är det?' => '10–15 per 100 000 födda barn (ungefär 1 av 6 700–10 000), enligt Socialstyrelsens senaste siffror. Tillståndet är vanligare tidigt i graviditeten; många graviditeter avslutas spontant.',
				'Vanliga kännetecken' => 'Låg födelsevikt och dålig tillväxt, missbildningar i hjärtat och ofta i njurar och andra organ, en karakteristisk knuten handställning och svår intellektuell funktionsnedsättning.',
				'Att leva med Edwards syndrom' => 'Prognosen är allvarlig. En majoritet av barnen lever kortare tid än ett år, men enstaka barn lever längre. Vilken vård barnet får anpassas efter barnets behov och familjens önskemål – vården kan vara både symtomlindrande och aktiv, till exempel operationer eller annan medicinsk behandling. Beslut om vårdinsatser tas alltid tillsammans med föräldrarna, med stöd av vårdteamet.',
				'Vad ett NIPT-resultat betyder' => 'NIPT har hög känslighet för trisomi 18. Ett avvikande besked bekräftas med diagnostiskt prov och kombineras med ultraljud. Se faktarutan.',
				'Stöd och mer information' => 'Fostermedicinsk enhet, kurator och genetisk vägledning. Riksförbundet Sällsynta diagnoser.',
			),
		),

		'pataus-syndrom-trisomi-13' => array(
			'group' => 'Vanliga trisomier',
			'title' => 'Trisomi 13 – Pataus syndrom',
			'image' => 'pataus-syndrom-trisomi-13.jpg',
			'sections' => array(
				'Vad är det?' => 'En extra kopia av kromosom 13. Liksom Edwards syndrom påverkar det flera organsystem och är ett allvarligt tillstånd.',
				'Hur vanligt är det?' => 'Ungefär 5 per 100 000 födda barn (ungefär 1 av 20 000), enligt Socialstyrelsens siffror för Sverige.',
				'Vanliga kännetecken' => 'Missbildningar i hjärnans utveckling, hjärtfel, läpp- och gomspalt, extra fingrar eller tår och ögonmissbildningar. Svår intellektuell funktionsnedsättning.',
				'Att leva med Pataus syndrom' => 'Prognosen är allvarlig; de flesta barn lever från några dagar upp till det första levnadsåret, enstaka längre. Vilken vård barnet får anpassas efter barnets behov och familjens önskemål – vården kan vara både symtomlindrande och aktiv, till exempel operationer eller annan medicinsk behandling.',
				'Vad ett NIPT-resultat betyder' => 'NIPT upptäcker de flesta fall av trisomi 13. Bekräftas alltid med diagnostiskt prov och ultraljud. Se faktarutan.',
				'Stöd och mer information' => 'Fostermedicinsk enhet, kurator, genetisk vägledning, Riksförbundet Sällsynta diagnoser.',
			),
		),

		'turners-syndrom' => array(
			'group' => 'Könskromosomavvikelser',
			'group_intro' => 'Könskromosomavvikelser innebär att antalet X- eller Y-kromosomer avviker från det vanliga (46,XX eller 46,XY). Många av tillstånden ger lindriga eller inga symtom, och en del personer får aldrig veta att de har avvikelsen. NIPT ger en sannolikhetsbedömning; könskromosomavvikelser har lägre träffsäkerhet än de vanliga trisomierna och behöver alltid bekräftas.',
			'title' => 'Turners syndrom (45,X)',
			'image' => 'turners-syndrom.jpg',
			'sections' => array(
				'Vad är det?' => 'Flickor och kvinnor med Turners syndrom har bara en X-kromosom i stället för två (45,X), eller saknar delar av den andra X-kromosomen. Det är den enda monosomin som är förenlig med liv.',
				'Hur vanligt är det?' => 'Ungefär 1 av 2 000–2 500 födda flickor. Många graviditeter med 45,X avslutas dock spontant tidigt.',
				'Vanliga kännetecken' => 'Kortväxthet, ägglossning som uteblir (de flesta behöver hormonbehandling för att komma in i puberteten och är ofta ofruktsamma), samt en ökad risk för hjärt- och njurpåverkan. Begåvningen är i regel normal, men vissa har svårt med spatial förmåga och matematik.',
				'Att leva med Turners syndrom' => 'Med tillväxthormon i barndomen och östrogen från tonåren mår de flesta bra. Med rätt behandling och regelbundna kontroller kan de flesta leva ett långt och aktivt liv – det är särskilt viktigt att följa hjärtat och blodtrycket, eftersom hjärt-kärlproblem är den vanligaste orsaken till en förkortad livslängd vid Turners syndrom. Graviditet kan i vissa fall bli möjlig med äggdonation.',
				'Vad ett NIPT-resultat betyder' => 'NIPT kan ge falska larm för 45,X, bland annat för att den gravida själv kan ha celler med förlorad X-kromosom (vanligare med åldern). Bekräftas alltid. Se faktarutan.',
				'Stöd och mer information' => 'Svenska Turnerföreningen, endokrinmottagning, 1177.',
			),
		),

		'klinefelters-syndrom' => array(
			'group' => 'Könskromosomavvikelser',
			'title' => 'Klinefelters syndrom (47,XXY)',
			'image' => 'klinefelters-syndrom.jpg',
			'sections' => array(
				'Vad är det?' => 'Pojkar och män med Klinefelters syndrom har en extra X-kromosom (47,XXY).',
				'Hur vanligt är det?' => 'Ungefär 1 av 500–1 000 pojkar. Många får diagnosen först i vuxen ålder, ofta i samband med utredning för ofrivillig barnlöshet, och en del får den aldrig.',
				'Vanliga kännetecken' => 'Längre kroppslängd än förväntat, små testiklar och sänkt testosteronnivå (många behöver testosterontillskott från puberteten), oftast infertilitet samt i en del fall lindriga språk- och inlärningssvårigheter. Begåvningen är vanligtvis normal.',
				'Att leva med Klinefelters syndrom' => 'Med testosteronbehandling vid behov är prognosen god. Många lever utan att märka av tillståndet i vardagen. Biologiskt föräldraskap kan ibland bli möjligt med spermieuttag och IVF.',
				'Vad ett NIPT-resultat betyder' => 'NIPT ger en sannolikhetsbedömning som ska bekräftas. Se faktarutan.',
				'Stöd och mer information' => 'Klinefelterföreningen i Sverige, endokrin- och androlog­mottagning.',
			),
		),

		'trippel-x-47-xxx' => array(
			'group' => 'Könskromosomavvikelser',
			'title' => 'Trippel X (47,XXX)',
			'image' => 'trippel-x-47-xxx.jpg',
			'sections' => array(
				'Vad är det?' => 'Flickor och kvinnor med trippel X har en extra X-kromosom (47,XXX). Kallas även trisomi X.',
				'Hur vanligt är det?' => 'Ungefär 1 av 1 000 födda flickor. De flesta får aldrig diagnosen eftersom symtomen ofta är få eller saknas.',
				'Vanliga kännetecken' => 'Många har inga tydliga tecken alls. En del är längre än genomsnittet och kan ha lindriga tal- eller inlärningssvårigheter i skolåldern. Puberteten och fruktsamheten är oftast normala.',
				'Att leva med trippel X' => 'Prognosen är god. Vid behov ges stöd i skolan och kontakt med logoped.',
				'Vad ett NIPT-resultat betyder' => 'Sannolikhetsbedömning som ska bekräftas. Se faktarutan.',
				'Stöd och mer information' => '1177, barn- och skolhälsovård, genetisk vägledning vid behov.',
			),
		),

		'xyy-47-xyy' => array(
			'group' => 'Könskromosomavvikelser',
			'title' => 'XYY (47,XYY)',
			'image' => 'xyy-47-xyy.jpg',
			'sections' => array(
				'Vad är det?' => 'Pojkar och män med XYY har en extra Y-kromosom (47,XYY). Kallas ibland Jacobs syndrom.',
				'Hur vanligt är det?' => 'Ungefär 1 av 1 000 födda pojkar. De flesta får aldrig diagnosen.',
				'Vanliga kännetecken' => 'Längre kroppslängd än förväntat är det vanligaste. En del har försenad tal- och språkutveckling, läs- och skrivsvårigheter eller ökad förekomst av adhd eller autismspektrumtillstånd. De flesta har en begåvning inom normalområdet och normal fruktsamhet, men en del kan behöva extra stöd med språk eller skolarbete.',
				'Viktigt att veta' => 'Äldre beskrivningar kopplade XYY till aggressivitet och kriminalitet. Det stämmer inte – forskningen ger inte stöd för någon sådan koppling, och vi beskriver tillståndet neutralt.',
				'Att leva med XYY' => 'Prognosen är god. Vid behov ges tidigt stöd med språk och i skolan.',
				'Vad ett NIPT-resultat betyder' => 'Sannolikhetsbedömning som ska bekräftas. Se faktarutan.',
				'Stöd och mer information' => '1177, barnhälsovård, logoped, genetisk vägledning vid behov.',
			),
		),

		'trisomi-16' => array(
			'group' => 'Sällsynta trisomier och monosomier',
			'group_intro' => 'NIPT Pro kan också ge utslag för mindre vanliga trisomier och monosomier på andra kromosomer. Ett sådant fynd beror ofta på att avvikelsen bara finns i moderkakan och inte hos fostret (så kallad begränsad placentamosaik). Det kräver noggrant ultraljud och oftast fostervattenprov, och kan vara förknippat med att moderkakan fungerar sämre – till exempel tillväxthämning. I många av dessa graviditeter är fostret friskt.',
			'title' => 'Trisomi 16',
			'image' => 'trisomi-16.jpg',
			'body' => 'Trisomi 16 är en vanlig kromosomavvikelse vid tidiga missfall. En fullständig trisomi 16 leder nästan alltid till tidigt missfall. I graviditeter som fortsätter finns avvikelsen ofta bara i en del av moderkakan eller kroppens celler (begränsad placentamosaik eller mosaik trisomi 16), vilket kan ge tillväxthämning, för tidig födsel och havandeskapsförgiftning. NIPT fångar ofta upp trisomi 16 just för att den finns i moderkakan. Utreds med ultraljud och fostervattenprov.',
		),

		'trisomi-22' => array(
			'group' => 'Sällsynta trisomier och monosomier',
			'title' => 'Trisomi 22',
			'image' => 'trisomi-22.jpg',
			'body' => 'Fullständig trisomi 22 leder oftast till tidigt missfall. Mosaikformer och partiella former kan förekomma hos födda barn och ge hjärtfel, tillväxthämning och utvecklingsförsening i varierande grad. Ett NIPT-utslag beror ofta på moderkakan. Utreds med ultraljud och fostervattenprov.',
		),

		'trisomi-9' => array(
			'group' => 'Sällsynta trisomier och monosomier',
			'title' => 'Trisomi 9',
			'image' => 'trisomi-9.jpg',
			'body' => 'Fullständig trisomi 9 är sällsynt hos födda barn och leder oftast till missfall. Mosaik trisomi 9 kan ge missbildningar i hjärta och skelett, karakteristiska ansiktsdrag och utvecklingsförsening, med stor variation. Utreds med ultraljud och fostervattenprov.',
		),

		'ovriga-sallsynta-trisomier' => array(
			'group' => 'Sällsynta trisomier och monosomier',
			'title' => 'Övriga sällsynta trisomier och monosomier',
			'image' => 'ovriga-sallsynta-trisomier.jpg',
			'body' => 'NIPT Pro screenar även för ett antal andra, ovanliga trisomier och monosomier utöver de som beskrivs ovan. Vilka som ingår beror på vilket analysalternativ som valts, och testet fångar inte upp alla möjliga kromosomavvikelser. Ett sådant fynd tolkas alltid tillsammans med ultraljud och kräver bekräftande prov. En genetisk vägledare hjälper dig att förstå vad just ditt resultat betyder.',
		),

		'22q11-deletionssyndrom-digeorge' => array(
			'group' => 'Mikrodeletioner och mikroduplikationer',
			'group_intro' => 'En mikrodeletion betyder att en liten bit av en kromosom saknas; en mikroduplikation att en liten bit finns i dubbel uppsättning. NIPT Pro kan screena för ett stort antal sådana förändringar – ett panel på cirka 92 syndrom. Testet kan upptäcka många större deletioner och duplikationer, men inte alla små genetiska förändringar (upplösningen är ungefär 3 Mbp, och för 22q11.2 ned till ungefär 1 Mbp). Screening för mikrodeletioner är mindre väl beprövad än screening för trisomi 21, 18 och 13, med fler falska larm – bekräftande prov är därför särskilt viktigt här.',
			'title' => '22q11.2-deletionssyndrom (DiGeorges syndrom)',
			'image' => '22q11-deletionssyndrom-digeorge.jpg',
			'sections' => array(
				'Vad är det?' => 'En liten del av den långa armen på kromosom 22 saknas. Tillståndet kallas även DiGeorges syndrom eller velokardiofacialt syndrom och är den vanligaste mikrodeletionen.',
				'Hur vanligt är det?' => 'Ungefär 1 av 2 000–4 000 födda barn. I omkring 9 av 10 fall är avvikelsen nyuppkommen, alltså inte nedärvd. Sannolikheten är oberoende av den gravidas ålder.',
				'Vanliga kännetecken' => 'Stor variation, även inom samma familj. Vanligt är medfött hjärtfel, gomavvikelser eller nasalt tal, nedsatt immunförsvar, låga kalkvärden hos nyfödda, inlärningssvårigheter och vissa gemensamma ansiktsdrag. I vuxen ålder finns en ökad risk för psykisk sjukdom, bland annat schizofreni.',
				'Att leva med 22q11.2-deletion' => 'Många lever ett självständigt liv. Tidig upptäckt gör att hjärta, immunförsvar, kalk och tal kan följas och behandlas i tid, vilket har stor betydelse. Uppföljningen är tvärprofessionell.',
				'Vad ett NIPT-resultat betyder' => 'Analysen har högre upplösning för 22q11.2 än för många andra tillstånd i panelen, men falska larm kan förekomma. Vid ett avvikande resultat erbjuds du vidare utredning – vilket prov som passar bäst beror på vilken avvikelse som hittats. Se faktarutan.',
				'Stöd och mer information' => '22q11-föreningen i Sverige, Socialstyrelsens kunskapsdatabas om sällsynta hälsotillstånd, regionens kliniska genetik.',
			),
		),

		'1p36-deletionssyndrom' => array(
			'group' => 'Mikrodeletioner och mikroduplikationer',
			'title' => '1p36-deletionssyndrom',
			'image' => '1p36-deletionssyndrom.jpg',
			'body' => 'En bit längst ut på kromosom 1:s korta arm saknas. Förekommer hos ungefär 1 av 5 000–10 000 födda barn. Vanligt är nedsatt muskelspänning, intellektuell funktionsnedsättning, epilepsi, hjärtfel eller hjärtmuskelsjukdom, hörsel- och synnedsättning samt begränsat tal. Uppföljning sker via barnneurolog och habilitering. Ett avvikande NIPT-resultat utreds vidare med diagnostiskt prov och genetisk analys.',
		),

		'wolf-hirschhorns-syndrom' => array(
			'group' => 'Mikrodeletioner och mikroduplikationer',
			'title' => 'Wolf-Hirschhorns syndrom (4p-deletion)',
			'image' => 'wolf-hirschhorns-syndrom.jpg',
			'body' => 'En bit av kromosom 4:s korta arm (4p16.3) saknas. Sällsynt, ungefär 1 av 50 000 födda barn. Kännetecknas av en karakteristisk ansiktsprofil, dålig tillväxt, intellektuell funktionsnedsättning, epilepsi hos många samt missbildningar i hjärta, skelett och njurar. Matningssvårigheter är vanliga tidigt. Uppföljning via barnneurolog och habilitering.',
		),

		'cri-du-chat-syndrom' => array(
			'group' => 'Mikrodeletioner och mikroduplikationer',
			'title' => 'Cri du chat-syndrom (5p-deletion)',
			'image' => 'cri-du-chat-syndrom.jpg',
			'body' => 'En del av kromosom 5:s korta arm saknas. Namnet ("kattskrik") kommer av att spädbarn ofta har ett ljust, jamande skrik. Förekommer hos ungefär 1 av 15 000–50 000 födda barn. Vanligt är litet huvudomfång, nedsatt muskelspänning, intellektuell funktionsnedsättning och försenad tal- och motorisk utveckling. Med habilitering och stöd blir livslängden ofta nära normal.',
		),

		'prader-willis-syndrom' => array(
			'group' => 'Mikrodeletioner och mikroduplikationer',
			'title' => 'Prader-Willis syndrom (15q-deletion)',
			'image' => 'prader-willis-syndrom.jpg',
			'body' => 'Prader-Willis syndrom kan orsakas på flera olika sätt. Vanligast (ungefär 7 av 10 fall) är att en bit av kromosom 15 saknas på den kopia som kommer från fadern – det är den formen NIPT Pro kan upptäcka. Syndromet kan också bero på andra genetiska mekanismer som inte syns med den här typen av test; <strong>ett normalt NIPT-resultat kan därför inte utesluta Prader-Willis syndrom.</strong> Oavsett bakomliggande orsak förekommer det hos ungefär 1 av 15 000–25 000 födda barn. Som nyfödd ses uttalad muskelslapphet och sug- och ätsvårigheter. Senare i barndomen vänds bilden till kraftigt ökad aptit med risk för fetma om kosten inte styrs. Även kortväxthet, hormonell påverkan, intellektuell funktionsnedsättning och beteendemässiga utmaningar förekommer. Behandlas bland annat med tillväxthormon och strukturerat koststöd.',
		),

		'angelmans-syndrom' => array(
			'group' => 'Mikrodeletioner och mikroduplikationer',
			'title' => 'Angelmans syndrom (15q-deletion)',
			'image' => 'angelmans-syndrom.jpg',
			'body' => 'Angelmans syndrom kan orsakas av flera olika genetiska förändringar. Vanligast (ungefär 7 av 10 fall) är att en bit av kromosom 15 saknas på den kopia som kommer från modern – det är den formen NIPT Pro kan upptäcka. Syndromet kan också bero på andra genetiska förändringar, bland annat en förändring i en enskild gen, som inte syns med den här typen av test; <strong>ett normalt NIPT-resultat utesluter därför inte syndromet.</strong> Oavsett bakomliggande orsak förekommer det hos ungefär 1 av 15 000–20 000 födda barn. Kännetecknas av svår intellektuell funktionsnedsättning, mycket litet eller inget talat språk, balans- och koordinationssvårigheter, epilepsi och ett glatt humör med mycket skratt. Sömnsvårigheter är vanliga. Uppföljning via barnneurolog och habilitering.',
		),

		'jacobsens-syndrom' => array(
			'group' => 'Mikrodeletioner och mikroduplikationer',
			'title' => 'Jacobsens syndrom (11q-deletion)',
			'image' => 'jacobsens-syndrom.jpg',
			'body' => 'En bit längst ut på kromosom 11:s långa arm saknas. Mycket sällsynt, ungefär 1 av 100 000 födda barn. Vanligt är dålig tillväxt, utvecklingsförsening, karakteristiska ansiktsdrag, hjärtfel och en medfödd blödningsbenägenhet på grund av påverkade blodplättar. Kräver hematologisk uppföljning.',
		),

		'ovriga-mikrodeletioner' => array(
			'group' => 'Mikrodeletioner och mikroduplikationer',
			'title' => 'Övriga mikrodeletioner och mikroduplikationer',
			'image' => 'ovriga-mikrodeletioner.jpg',
			'body' => 'Panelen omfattar cirka 92 syndrom. Utöver de ovan nämnda ingår bland annat Langer-Giedions syndrom (8q-deletion). Vad en mikroduplikation innebär varierar mycket beroende på vilken del av kromosomen som är påverkad – en del ger få eller inga symtom, medan andra kan ge tydligare påverkan. Alla avvikande fynd tolkas tillsammans med ultraljud, och du erbjuds vidare utredning med det diagnostiska prov och den genetiska analys som passar bäst för just det fyndet, med stöd av genetisk vägledning.',
		),

	);
}

function niptonline_faktakollen_glossary_terms() {
	return array(
		'Kromosom' => 'De strukturer i kroppens celler som bär arvsmassan (DNA). En människa har normalt 46 kromosomer i varje cell, ordnade i 23 par – ett par från vardera föräldern.',
		'Autosom' => 'De 22 första kromosomparen (nummer 1–22), det vill säga alla kromosomer utom könskromosomerna. En avvikelse på en autosom, till exempel en extra kromosom 21, kallas en autosomal avvikelse.',
		'Könskromosom' => 'Det 23:e kromosomparet, som avgör biologiskt kön: XX hos flickor/kvinnor, XY hos pojkar/män. En avvikelse i antalet könskromosomer kallas en könskromosomavvikelse.',
		'Trisomi' => 'Att ha tre kopior av en kromosom i stället för det normala två. Till exempel innebär trisomi 21 (Downs syndrom) tre kopior av kromosom 21. "Tri-" betyder tre.',
		'Monosomi' => 'Att bara ha en kopia av en kromosom i stället för två. "Mono-" betyder en. Turners syndrom (45,X) är den enda monosomin som är förenlig med liv.',
		'Mosaik / mosaicism' => 'Att en avvikelse (till exempel en trisomi) bara finns i en del av kroppens celler, medan resten har det vanliga antalet kromosomer. Ju färre celler som är påverkade, desto mildare blir ofta effekten.',
		'Begränsad placentamosaik' => 'Att en kromosomavvikelse bara finns i moderkakans celler, inte i fostrets egna celler. Eftersom NIPT analyserar DNA från moderkakan kan testet visa en avvikelse trots att fostret i praktiken är kromosomalt friskt – en av anledningarna till att ett avvikande NIPT-resultat alltid behöver bekräftas.',
		'Deletion (och mikrodeletion)' => 'Att en bit av en kromosom saknas. En mikrodeletion är en mycket liten sådan bit – för liten för att synas i ett vanligt kromosomtest, men tillräckligt stor för att NIPT eller en mikroarray-analys ska kunna upptäcka den.',
		'Duplikation (och mikroduplikation)' => 'Motsatsen till en deletion: en bit av en kromosom finns i dubbel uppsättning i stället för enkel.',
		'Fritt fetalt DNA / fetal fraktion' => 'Små bitar av arvsmassa från moderkakan som cirkulerar fritt i den gravidas blod – det är det NIPT analyserar. Fetal fraktion är andelen av det totala DNA:t i blodprovet som kommer från moderkakan.',
		'Screening' => 'En undersökning som beräknar sannolikhet, inte ett säkert svar. NIPT och KUB är båda screeningtester.',
		'Diagnostiskt prov' => 'Ett prov som ger ett säkert svar, till skillnad från ett screeningtest. Moderkaksprov (CVS) och fostervattenprov (amniocentes) är diagnostiska prover.',
		'Moderkaksprov (CVS)' => 'Ett diagnostiskt prov där man tar ett litet vävnadsprov från moderkakan, oftast från graviditetsvecka 11.',
		'Fostervattenprov (amniocentes)' => 'Ett diagnostiskt prov där man tar ett prov av fostervattnet med en tunn nål genom bukväggen, från graviditetsvecka 15.',
		'Mikroarray (kromosomal mikroarray)' => 'En laboratoriemetod som används vid diagnostiska prover för att leta efter mycket små deletioner och duplikationer.',
		'Genetisk vägledning' => 'Samtalsstöd med en specialiserad rådgivare eller läkare som hjälper dig förstå vad ett provsvar betyder, både före och efter ett test.',
	);
}

function niptonline_faktakollen_glossary_sidebar_html() {
	$terms = niptonline_faktakollen_glossary_terms();
	$html  = '<aside class="fkl-glossary" id="fkl-glossary">';
	$html .= '<button type="button" class="fkl-glossary-toggle" id="fkl-glossary-toggle" aria-expanded="false" aria-controls="fkl-glossary-panel">';
	$html .= '<span class="fkl-glossary-toggle-label">Ordlista</span>';
	$html .= '<svg class="fkl-glossary-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M6 9L12 15L18 9" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
	$html .= '</button>';
	$html .= '<div class="fkl-glossary-panel" id="fkl-glossary-panel">';
	$html .= '<div class="fkl-glossary-list">';
	foreach ( $terms as $term => $def ) {
		$html .= '<div class="fkl-gterm">';
		$html .= '<button type="button" class="fkl-gterm-q">' . esc_html( $term ) . '<svg class="fkl-gterm-chevron" width="13" height="13" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M6 9L12 15L18 9" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></button>';
		$html .= '<p class="fkl-gterm-a">' . esc_html( $def ) . '</p>';
		$html .= '</div>';
	}
	$html .= '</div></div></aside>';
	// No-flash bootstrap: på breda skärmar (>=1140px) ska sidebaren vara öppen som standard.
	$html .= '<script>(function(){if(window.innerWidth>=1140){var s=document.getElementById("fkl-glossary");if(s)s.classList.add("open");}})();</script>';
	return $html;
}
