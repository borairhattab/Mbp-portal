<?php
// NO-SJEKK: svenska patientföreningar och 1177 är ersatta med generella formuleringar och Helsenorge.
// Lägg in verifierade norska organisationer före publicering. Statistiken från Socialstyrelsen gäller Sverige.
/**
 * Faktakollen – strukturerad innehållsdata för de 20 syndrom-sidorna.
 * Läses av niptonline_render_faktakollen_syndrom() i functions.php.
 * Innehåll: faktakollen-del1-syndrom.md (medicinskt granskat 2026-09-12).
 */

function niptonline_faktakollen_disclaimer_html() {
	return '<div class="fkl-disclaimer">
		<p class="fkl-disclaimer-h">NIPT er en screeningtest – ikke en diagnose.</p>
		<p>NIPT beregner sannsynligheten for en tilstand ved å analysere arvestoff fra morkaken i den gravides blod. De aller fleste får svar om lav sannsynlighet.</p>
		<p>Et <strong>avvikende resultat betyr ikke at fosteret har tilstanden.</strong> Det må alltid bekreftes med en diagnostisk prøve – morkakeprøve (CVS) eller fostervannsprøve (amniocentese) – før man trekker noen konklusjoner.</p>
		<p>Ved et avvikende resultat blir du kontaktet av din ansvarlige lege til et digitalt videomøte, der legen veileder deg videre til neste steg – vanligvis genetisk veiledning og supplerende prøvetaking. Screening for mikrodelesjoner er mindre godt utprøvd enn screening for trisomi 21, 18 og 13, med flere falske alarmer – en bekreftende prøve er derfor særlig viktig der.</p>
	</div>';
}

function niptonline_faktakollen_syndrom_data() {
	return array(

		'downs-syndrom-trisomi-21' => array(
			'group' => 'Vanlige trisomier',
			'title' => 'Trisomi 21 – Downs syndrom',
			'image' => 'downs-syndrom-trisomi-21.jpg',
			'sections' => array(
				'Hva er det?' => 'Downs syndrom innebærer at det finnes en ekstra kopi av kromosom 21 i kroppens celler, altså tre i stedet for to. Det er det vanligste kromosomavviket blant nyfødte og den vanligste genetiske årsaken til at barn trenger ekstra støtte til læring og utvikling.',
				'Hvor vanlig er det?' => 'Omtrent 1 av 500–1 000 nyfødte barn. Sannsynligheten øker med den gravides alder, men barn med Downs syndrom fødes i alle aldersgrupper.',
				'Vanlige kjennetegn' => 'Lav muskelspenning som nyfødt, enkelte felles ansiktstrekk og en lett til moderat utviklingshemming – det innebærer blant annet vansker med læring og problemløsning. Omtrent halvparten fødes med en hjertefeil som ofte kan opereres. Det er økt risiko for blant annet nedsatt hørsel og syn, forstyrrelser i skjoldkjertelen og problemer med mage-tarmkanalen. Hvor mye støtte en person trenger, varierer mye fra individ til individ.',
				'Å leve med Downs syndrom' => 'De fleste lærer å gå, snakke, lese og skrive, går på skole med støtte og kan som voksne jobbe, ha relasjoner og egen bolig med tilpasset hjelp. Forventet levealder er i dag omkring 60 år. Tidlig innsats – habilitering, logopedi, fysioterapi – har stor betydning.',
				'Hva et NIPT-resultat betyr' => 'NIPT finner de aller fleste svangerskap med trisomi 21 (over 99 %). Et avvikende svar skal likevel alltid bekreftes med morkakeprøve eller fostervannsprøve. Se faktaboksen.',
				'Støtte og mer informasjon' => 'Pasientforeninger for Downs syndrom, Helsenorge, fostermedisinsk avdeling og genetisk veiledning.',
			),
		),

		'edwards-syndrom-trisomi-18' => array(
			'group' => 'Vanlige trisomier',
			'title' => 'Trisomi 18 – Edwards syndrom',
			'image' => 'edwards-syndrom-trisomi-18.jpg',
			'sections' => array(
				'Hva er det?' => 'En ekstra kopi av kromosom 18. Det påvirker mange av kroppens organer allerede i fosterlivet og er en alvorlig tilstand.',
				'Hvor vanlig er det?' => '10–15 per 100 000 fødte barn (omtrent 1 av 6 700–10 000), ifølge de nyeste tallene fra den svenske Socialstyrelsen. Tilstanden er vanligere tidlig i svangerskapet; mange svangerskap avsluttes spontant.',
				'Vanlige kjennetegn' => 'Lav fødselsvekt og dårlig vekst, misdannelser i hjertet og ofte i nyrer og andre organer, en karakteristisk knyttet håndstilling og alvorlig utviklingshemming.',
				'Å leve med Edwards syndrom' => 'Prognosen er alvorlig. Et flertall av barna lever kortere enn ett år, men enkelte barn lever lenger. Behandlingen barnet får, tilpasses barnets behov og familiens ønsker – den kan være både symptomlindrende og aktiv, for eksempel operasjoner eller annen medisinsk behandling. Beslutninger om behandling tas alltid sammen med foreldrene, med støtte fra behandlingsteamet.',
				'Hva et NIPT-resultat betyr' => 'NIPT har høy sensitivitet for trisomi 18. Et avvikende svar bekreftes med diagnostisk prøve og kombineres med ultralyd. Se faktaboksen.',
				'Støtte og mer informasjon' => 'Fostermedisinsk avdeling, sosionom eller psykolog og genetisk veiledning. Interesseorganisasjoner for sjeldne diagnoser.',
			),
		),

		'pataus-syndrom-trisomi-13' => array(
			'group' => 'Vanlige trisomier',
			'title' => 'Trisomi 13 – Pataus syndrom',
			'image' => 'pataus-syndrom-trisomi-13.jpg',
			'sections' => array(
				'Hva er det?' => 'En ekstra kopi av kromosom 13. I likhet med Edwards syndrom påvirker den flere organsystemer og er en alvorlig tilstand.',
				'Hvor vanlig er det?' => 'Omtrent 5 per 100 000 fødte barn (omtrent 1 av 20 000), ifølge tall for Sverige fra den svenske Socialstyrelsen.',
				'Vanlige kjennetegn' => 'Misdannelser i hjernens utvikling, hjertefeil, leppe- og ganespalte, ekstra fingre eller tær og øyemisdannelser. Alvorlig utviklingshemming.',
				'Å leve med Pataus syndrom' => 'Prognosen er alvorlig; de fleste barn lever fra noen dager opp til det første leveåret, enkelte lenger. Behandlingen barnet får, tilpasses barnets behov og familiens ønsker – den kan være både symptomlindrende og aktiv, for eksempel operasjoner eller annen medisinsk behandling.',
				'Hva et NIPT-resultat betyr' => 'NIPT oppdager de fleste tilfeller av trisomi 13. Bekreftes alltid med diagnostisk prøve og ultralyd. Se faktaboksen.',
				'Støtte og mer informasjon' => 'Fostermedisinsk avdeling, sosionom eller psykolog, genetisk veiledning og interesseorganisasjoner for sjeldne diagnoser.',
			),
		),

		'turners-syndrom' => array(
			'group' => 'Kjønnskromosomavvik',
			'group_intro' => 'Kjønnskromosomavvik innebærer at antallet X- eller Y-kromosomer avviker fra det vanlige (46,XX eller 46,XY). Mange av tilstandene gir milde eller ingen symptomer, og noen får aldri vite at de har avviket. NIPT gir en sannsynlighetsvurdering; kjønnskromosomavvik har lavere treffsikkerhet enn de vanlige trisomiene og må alltid bekreftes.',
			'title' => 'Turners syndrom (45,X)',
			'image' => 'turners-syndrom.jpg',
			'sections' => array(
				'Hva er det?' => 'Jenter og kvinner med Turners syndrom har bare ett X-kromosom i stedet for to (45,X), eller mangler deler av det andre X-kromosomet. Det er den eneste monosomien som er forenlig med liv.',
				'Hvor vanlig er det?' => 'Omtrent 1 av 2 000–2 500 fødte jenter. Mange svangerskap med 45,X avsluttes likevel spontant tidlig.',
				'Vanlige kjennetegn' => 'Kortvoksthet, manglende eggløsning (de fleste trenger hormonbehandling for å komme i puberteten og er ofte infertile) og økt risiko for påvirkning på hjerte og nyrer. Evnenivået er som regel normalt, men noen har vansker med romforståelse og matematikk.',
				'Å leve med Turners syndrom' => 'Med veksthormon i barndommen og østrogen fra tenårene har de fleste det bra. Med riktig behandling og regelmessige kontroller kan de fleste leve et langt og aktivt liv – det er særlig viktig å følge opp hjertet og blodtrykket, siden hjerte- og karproblemer er den vanligste årsaken til forkortet levetid ved Turners syndrom. Graviditet kan i noen tilfeller bli mulig med eggdonasjon.',
				'Hva et NIPT-resultat betyr' => 'NIPT kan gi falske alarmer for 45,X, blant annet fordi den gravide selv kan ha celler som har mistet X-kromosomet (vanligere med alderen). Bekreftes alltid. Se faktaboksen.',
				'Støtte og mer informasjon' => 'Pasientforeninger for Turners syndrom, endokrinologisk poliklinikk og Helsenorge.',
			),
		),

		'klinefelters-syndrom' => array(
			'group' => 'Kjønnskromosomavvik',
			'title' => 'Klinefelters syndrom (47,XXY)',
			'image' => 'klinefelters-syndrom.jpg',
			'sections' => array(
				'Hva er det?' => 'Gutter og menn med Klinefelters syndrom har et ekstra X-kromosom (47,XXY).',
				'Hvor vanlig er det?' => 'Omtrent 1 av 500–1 000 gutter. Mange får diagnosen først i voksen alder, ofte i forbindelse med utredning for ufrivillig barnløshet, og noen får den aldri.',
				'Vanlige kjennetegn' => 'Høyere kroppshøyde enn forventet, små testikler og lavt testosteronnivå (mange trenger testosterontilskudd fra puberteten), oftest infertilitet og i noen tilfeller milde språk- og lærevansker. Evnenivået er vanligvis normalt.',
				'Å leve med Klinefelters syndrom' => 'Med testosteronbehandling ved behov er prognosen god. Mange lever uten å merke tilstanden i hverdagen. Biologisk foreldreskap kan noen ganger bli mulig med uthenting av sædceller og IVF.',
				'Hva et NIPT-resultat betyr' => 'NIPT gir en sannsynlighetsvurdering som skal bekreftes. Se faktaboksen.',
				'Støtte og mer informasjon' => 'Pasientforeninger for Klinefelters syndrom og endokrinologisk eller andrologisk poliklinikk.',
			),
		),

		'trippel-x-47-xxx' => array(
			'group' => 'Kjønnskromosomavvik',
			'title' => 'Trippel X (47,XXX)',
			'image' => 'trippel-x-47-xxx.jpg',
			'sections' => array(
				'Hva er det?' => 'Jenter og kvinner med trippel X har et ekstra X-kromosom (47,XXX). Kalles også trisomi X.',
				'Hvor vanlig er det?' => 'Omtrent 1 av 1 000 fødte jenter. De fleste får aldri diagnosen, fordi symptomene ofte er få eller fraværende.',
				'Vanlige kjennetegn' => 'Mange har ingen tydelige tegn i det hele tatt. Noen er høyere enn gjennomsnittet og kan ha milde tale- eller lærevansker i skolealder. Puberteten og fruktbarheten er oftest normale.',
				'Å leve med trippel X' => 'Prognosen er god. Ved behov gis støtte på skolen og kontakt med logoped.',
				'Hva et NIPT-resultat betyr' => 'Sannsynlighetsvurdering som skal bekreftes. Se faktaboksen.',
				'Støtte og mer informasjon' => 'Helsenorge, helsestasjon og skolehelsetjeneste, genetisk veiledning ved behov.',
			),
		),

		'xyy-47-xyy' => array(
			'group' => 'Kjønnskromosomavvik',
			'title' => 'XYY (47,XYY)',
			'image' => 'xyy-47-xyy.jpg',
			'sections' => array(
				'Hva er det?' => 'Gutter og menn med XYY har et ekstra Y-kromosom (47,XYY). Kalles noen ganger Jacobs syndrom.',
				'Hvor vanlig er det?' => 'Omtrent 1 av 1 000 fødte gutter. De fleste får aldri diagnosen.',
				'Vanlige kjennetegn' => 'Høyere kroppshøyde enn forventet er det vanligste. Noen har forsinket tale- og språkutvikling, lese- og skrivevansker eller økt forekomst av ADHD eller autismespekterforstyrrelse. De fleste har evner innenfor normalområdet og normal fruktbarhet, men noen kan trenge ekstra støtte med språk eller skolearbeid.',
				'Viktig å vite' => 'Eldre beskrivelser koblet XYY til aggressivitet og kriminalitet. Det stemmer ikke – forskningen gir ikke støtte for en slik sammenheng, og vi beskriver tilstanden nøytralt.',
				'Å leve med XYY' => 'Prognosen er god. Ved behov gis tidlig støtte med språk og på skolen.',
				'Hva et NIPT-resultat betyr' => 'Sannsynlighetsvurdering som skal bekreftes. Se faktaboksen.',
				'Støtte og mer informasjon' => 'Helsenorge, helsestasjon, logoped, genetisk veiledning ved behov.',
			),
		),

		'trisomi-16' => array(
			'group' => 'Sjeldne trisomier og monosomier',
			'group_intro' => 'NIPT Pro kan også gi utslag for mindre vanlige trisomier og monosomier på andre kromosomer. Et slikt funn skyldes ofte at avviket bare finnes i morkaken og ikke hos fosteret (såkalt begrenset placentamosaikk). Det krever nøye ultralyd og oftest fostervannsprøve, og kan henge sammen med at morkaken fungerer dårligere – for eksempel veksthemming. I mange av disse svangerskapene er fosteret friskt.',
			'title' => 'Trisomi 16',
			'image' => 'trisomi-16.jpg',
			'body' => 'Trisomi 16 er et vanlig kromosomavvik ved tidlige spontanaborter. En fullstendig trisomi 16 fører nesten alltid til tidlig spontanabort. I svangerskap som fortsetter, finnes avviket ofte bare i en del av morkaken eller kroppens celler (begrenset placentamosaikk eller mosaikk trisomi 16), noe som kan gi veksthemming, for tidlig fødsel og svangerskapsforgiftning. NIPT fanger ofte opp trisomi 16 nettopp fordi den finnes i morkaken. Utredes med ultralyd og fostervannsprøve.',
		),

		'trisomi-22' => array(
			'group' => 'Sjeldne trisomier og monosomier',
			'title' => 'Trisomi 22',
			'image' => 'trisomi-22.jpg',
			'body' => 'Fullstendig trisomi 22 fører oftest til tidlig spontanabort. Mosaikkformer og partielle former kan forekomme hos fødte barn og gi hjertefeil, veksthemming og forsinket utvikling i varierende grad. Et NIPT-utslag skyldes ofte morkaken. Utredes med ultralyd og fostervannsprøve.',
		),

		'trisomi-9' => array(
			'group' => 'Sjeldne trisomier og monosomier',
			'title' => 'Trisomi 9',
			'image' => 'trisomi-9.jpg',
			'body' => 'Fullstendig trisomi 9 er sjelden hos fødte barn og fører oftest til spontanabort. Mosaikk trisomi 9 kan gi misdannelser i hjerte og skjelett, karakteristiske ansiktstrekk og forsinket utvikling, med stor variasjon. Utredes med ultralyd og fostervannsprøve.',
		),

		'ovriga-sallsynta-trisomier' => array(
			'group' => 'Sjeldne trisomier og monosomier',
			'title' => 'Øvrige sjeldne trisomier og monosomier',
			'image' => 'ovriga-sallsynta-trisomier.jpg',
			'body' => 'NIPT Pro screener også for en rekke andre, uvanlige trisomier og monosomier utover dem som er beskrevet over. Hvilke som er med, avhenger av hvilket analysealternativ som er valgt, og testen fanger ikke opp alle mulige kromosomavvik. Et slikt funn tolkes alltid sammen med ultralyd og krever en bekreftende prøve. En genetisk veileder hjelper deg å forstå hva akkurat ditt resultat betyr.',
		),

		'22q11-deletionssyndrom-digeorge' => array(
			'group' => 'Mikrodelesjoner og mikroduplikasjoner',
			'group_intro' => 'En mikrodelesjon betyr at en liten bit av et kromosom mangler; en mikroduplikasjon at en liten bit finnes i dobbelt utgave. NIPT Pro kan screene for et stort antall slike forandringer – et panel på omtrent 92 syndromer. Testen kan oppdage mange større delesjoner og duplikasjoner, men ikke alle små genetiske forandringer (oppløsningen er omtrent 3 Mbp, og for 22q11.2 ned til omtrent 1 Mbp). Screening for mikrodelesjoner er mindre godt utprøvd enn screening for trisomi 21, 18 og 13, med flere falske alarmer – en bekreftende prøve er derfor særlig viktig her.',
			'title' => '22q11.2-delesjonssyndrom (DiGeorges syndrom)',
			'image' => '22q11-deletionssyndrom-digeorge.jpg',
			'sections' => array(
				'Hva er det?' => 'En liten del av den lange armen på kromosom 22 mangler. Tilstanden kalles også DiGeorges syndrom eller velokardiofacialt syndrom og er den vanligste mikrodelesjonen.',
				'Hvor vanlig er det?' => 'Omtrent 1 av 2 000–4 000 fødte barn. I rundt 9 av 10 tilfeller er avviket nyoppstått, altså ikke arvet. Sannsynligheten er uavhengig av den gravides alder.',
				'Vanlige kjennetegn' => 'Stor variasjon, også innen samme familie. Vanlig er medfødt hjertefeil, avvik i ganen eller nasal tale, nedsatt immunforsvar, lave kalsiumverdier hos nyfødte, lærevansker og enkelte felles ansiktstrekk. I voksen alder er det økt risiko for psykisk sykdom, blant annet schizofreni.',
				'Å leve med 22q11.2-delesjon' => 'Mange lever et selvstendig liv. Tidlig oppdagelse gjør at hjerte, immunforsvar, kalsium og tale kan følges opp og behandles i tide, noe som har stor betydning. Oppfølgingen er tverrfaglig.',
				'Hva et NIPT-resultat betyr' => 'Analysen har høyere oppløsning for 22q11.2 enn for mange andre tilstander i panelet, men falske alarmer kan forekomme. Ved et avvikende resultat får du tilbud om videre utredning – hvilken prøve som passer best, avhenger av hvilket avvik som er funnet. Se faktaboksen.',
				'Støtte og mer informasjon' => 'Pasientforeninger for 22q11-delesjon, nasjonale kompetansetjenester for sjeldne diagnoser og medisinsk genetisk avdeling.',
			),
		),

		'1p36-deletionssyndrom' => array(
			'group' => 'Mikrodelesjoner og mikroduplikasjoner',
			'title' => '1p36-delesjonssyndrom',
			'image' => '1p36-deletionssyndrom.jpg',
			'body' => 'En bit ytterst på den korte armen av kromosom 1 mangler. Forekommer hos omtrent 1 av 5 000–10 000 fødte barn. Vanlig er lav muskelspenning, utviklingshemming, epilepsi, hjertefeil eller hjertemuskelsykdom, nedsatt hørsel og syn og begrenset tale. Oppfølging skjer hos barnenevrolog og habiliteringstjenesten. Et avvikende NIPT-resultat utredes videre med diagnostisk prøve og genetisk analyse.',
		),

		'wolf-hirschhorns-syndrom' => array(
			'group' => 'Mikrodelesjoner og mikroduplikasjoner',
			'title' => 'Wolf-Hirschhorns syndrom (4p-delesjon)',
			'image' => 'wolf-hirschhorns-syndrom.jpg',
			'body' => 'En bit av den korte armen på kromosom 4 (4p16.3) mangler. Sjeldent, omtrent 1 av 50 000 fødte barn. Kjennetegnes av en karakteristisk ansiktsprofil, dårlig vekst, utviklingshemming, epilepsi hos mange og misdannelser i hjerte, skjelett og nyrer. Spisevansker er vanlige tidlig. Oppfølging hos barnenevrolog og habiliteringstjenesten.',
		),

		'cri-du-chat-syndrom' => array(
			'group' => 'Mikrodelesjoner og mikroduplikasjoner',
			'title' => 'Cri du chat-syndrom (5p-delesjon)',
			'image' => 'cri-du-chat-syndrom.jpg',
			'body' => 'En del av den korte armen på kromosom 5 mangler. Navnet («katteskrik») kommer av at spedbarn ofte har et lyst, mjauende skrik. Forekommer hos omtrent 1 av 15 000–50 000 fødte barn. Vanlig er liten hodeomkrets, lav muskelspenning, utviklingshemming og forsinket tale- og motorisk utvikling. Med habilitering og støtte blir levetiden ofte nær normal.',
		),

		'prader-willis-syndrom' => array(
			'group' => 'Mikrodelesjoner og mikroduplikasjoner',
			'title' => 'Prader-Willis syndrom (15q-delesjon)',
			'image' => 'prader-willis-syndrom.jpg',
			'body' => 'Prader-Willis syndrom kan ha flere forskjellige årsaker. Vanligst (omtrent 7 av 10 tilfeller) er at en bit av kromosom 15 mangler på den kopien som kommer fra far – det er den formen NIPT Pro kan oppdage. Syndromet kan også skyldes andre genetiske mekanismer som ikke synes med denne typen test; <strong>et normalt NIPT-resultat kan derfor ikke utelukke Prader-Willis syndrom.</strong> Uansett årsak forekommer det hos omtrent 1 av 15 000–25 000 fødte barn. Hos nyfødte ses uttalt muskelslapphet og suge- og spisevansker. Senere i barndommen snur bildet til kraftig økt appetitt med risiko for fedme hvis kostholdet ikke styres. Også kortvoksthet, hormonell påvirkning, utviklingshemming og atferdsutfordringer forekommer. Behandles blant annet med veksthormon og strukturert kostveiledning.',
		),

		'angelmans-syndrom' => array(
			'group' => 'Mikrodelesjoner og mikroduplikasjoner',
			'title' => 'Angelmans syndrom (15q-delesjon)',
			'image' => 'angelmans-syndrom.jpg',
			'body' => 'Angelmans syndrom kan skyldes flere forskjellige genetiske forandringer. Vanligst (omtrent 7 av 10 tilfeller) er at en bit av kromosom 15 mangler på den kopien som kommer fra mor – det er den formen NIPT Pro kan oppdage. Syndromet kan også skyldes andre genetiske forandringer, blant annet en forandring i et enkelt gen, som ikke synes med denne typen test; <strong>et normalt NIPT-resultat utelukker derfor ikke syndromet.</strong> Uansett årsak forekommer det hos omtrent 1 av 15 000–20 000 fødte barn. Kjennetegnes av alvorlig utviklingshemming, svært lite eller ingen talespråk, vansker med balanse og koordinasjon, epilepsi og et blidt humør med mye latter. Søvnvansker er vanlige. Oppfølging hos barnenevrolog og habiliteringstjenesten.',
		),

		'jacobsens-syndrom' => array(
			'group' => 'Mikrodelesjoner og mikroduplikasjoner',
			'title' => 'Jacobsens syndrom (11q-delesjon)',
			'image' => 'jacobsens-syndrom.jpg',
			'body' => 'En bit ytterst på den lange armen av kromosom 11 mangler. Svært sjeldent, omtrent 1 av 100 000 fødte barn. Vanlig er dårlig vekst, forsinket utvikling, karakteristiske ansiktstrekk, hjertefeil og en medfødt blødningstendens på grunn av påvirkede blodplater. Krever hematologisk oppfølging.',
		),

		'ovriga-mikrodeletioner' => array(
			'group' => 'Mikrodelesjoner og mikroduplikasjoner',
			'title' => 'Øvrige mikrodelesjoner og mikroduplikasjoner',
			'image' => 'ovriga-mikrodeletioner.jpg',
			'body' => 'Panelet omfatter omtrent 92 syndromer. I tillegg til dem som er nevnt over, inngår blant annet Langer-Giedions syndrom (8q-delesjon). Hva en mikroduplikasjon innebærer, varierer mye etter hvilken del av kromosomet som er berørt – noen gir få eller ingen symptomer, mens andre kan gi tydeligere påvirkning. Alle avvikende funn tolkes sammen med ultralyd, og du får tilbud om videre utredning med den diagnostiske prøven og genetiske analysen som passer best for akkurat det funnet, med støtte av genetisk veiledning.',
		),

	);
}

function niptonline_faktakollen_glossary_terms() {
	return array(
		'Kromosom' => 'Strukturene i kroppens celler som bærer arvestoffet (DNA). Et menneske har normalt 46 kromosomer i hver celle, ordnet i 23 par – ett i hvert par fra hver forelder.',
		'Autosom' => 'De 22 første kromosomparene (nummer 1–22), det vil si alle kromosomer unntatt kjønnskromosomene. Et avvik på et autosom, for eksempel et ekstra kromosom 21, kalles et autosomalt avvik.',
		'Kjønnskromosom' => 'Det 23. kromosomparet, som avgjør biologisk kjønn: XX hos jenter/kvinner, XY hos gutter/menn. Et avvik i antall kjønnskromosomer kalles et kjønnskromosomavvik.',
		'Trisomi' => 'Å ha tre kopier av et kromosom i stedet for de vanlige to. Trisomi 21 (Downs syndrom) innebærer for eksempel tre kopier av kromosom 21. «Tri-» betyr tre.',
		'Monosomi' => 'Å ha bare én kopi av et kromosom i stedet for to. «Mono-» betyr én. Turners syndrom (45,X) er den eneste monosomien som er forenlig med liv.',
		'Mosaikk / mosaisisme' => 'At et avvik (for eksempel en trisomi) bare finnes i en del av kroppens celler, mens resten har det vanlige antallet kromosomer. Jo færre celler som er berørt, desto mildere blir ofte virkningen.',
		'Begrenset placentamosaikk' => 'At et kromosomavvik bare finnes i cellene i morkaken, ikke i fosterets egne celler. Siden NIPT analyserer DNA fra morkaken, kan testen vise et avvik selv om fosteret i praksis er kromosomalt friskt – en av grunnene til at et avvikende NIPT-resultat alltid må bekreftes.',
		'Delesjon (og mikrodelesjon)' => 'At en bit av et kromosom mangler. En mikrodelesjon er en svært liten slik bit – for liten til å synes i en vanlig kromosomtest, men stor nok til at NIPT eller en mikromatriseanalyse kan oppdage den.',
		'Duplikasjon (og mikroduplikasjon)' => 'Det motsatte av en delesjon: en bit av et kromosom finnes dobbelt i stedet for enkelt.',
		'Fritt føtalt DNA / føtal fraksjon' => 'Små biter av arvestoff fra morkaken som sirkulerer fritt i den gravides blod – det er dette NIPT analyserer. Føtal fraksjon er andelen av alt DNA i blodprøven som kommer fra morkaken.',
		'Screening' => 'En undersøkelse som beregner sannsynlighet, ikke et sikkert svar. NIPT og KUB er begge screeningtester.',
		'Diagnostisk prøve' => 'En prøve som gir et sikkert svar, i motsetning til en screeningtest. Morkakeprøve (CVS) og fostervannsprøve (amniocentese) er diagnostiske prøver.',
		'Morkakeprøve (CVS)' => 'En diagnostisk prøve der man tar en liten vevsprøve fra morkaken, oftest fra svangerskapsuke 11.',
		'Fostervannsprøve (amniocentese)' => 'En diagnostisk prøve der man tar en prøve av fostervannet med en tynn nål gjennom bukveggen, fra svangerskapsuke 15.',
		'Mikromatrise (kromosomal mikromatrise)' => 'En laboratoriemetode som brukes på diagnostiske prøver for å lete etter svært små delesjoner og duplikasjoner.',
		'Genetisk veiledning' => 'Samtalestøtte med en spesialisert rådgiver eller lege som hjelper deg å forstå hva et prøvesvar betyr, både før og etter en test.',
	);
}

function niptonline_faktakollen_glossary_sidebar_html() {
	$terms = niptonline_faktakollen_glossary_terms();
	$html  = '<aside class="fkl-glossary" id="fkl-glossary">';
	$html .= '<button type="button" class="fkl-glossary-toggle" id="fkl-glossary-toggle" aria-expanded="false" aria-controls="fkl-glossary-panel">';
	$html .= '<span class="fkl-glossary-toggle-label">Ordliste</span>';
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
