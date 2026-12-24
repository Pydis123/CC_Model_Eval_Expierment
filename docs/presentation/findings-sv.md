# Vilken Claude-modell ska du använda för vad? — Ett experiment

> **Uppdaterad 31 okt 2026 (v5).** Efter att v4 visade att 5.5-modellerna
> klarar hela det gamla testet byggde v5 nya uppgifter som kan skilja dem åt.
> Fyra av sju gör det. Se [Vad som ändrats till v5](#vad-som-ändrats-till-v5-okt-2026).
> De detaljerade tabellerna i brödtexten visar den tidigare omgången
> (Phase 2, Claude-5), som v4 och v5 nu överträffar på pass-rate.
>
> **Tillägg 8 nov 2026 (v6).** Tre lokala modeller från andra familjer
> (Qwen, Gemma, Nemotron) som granskare, ensamma och i par med Sonnet 5.5.
> Ingen hittar mer än vad en andra Claude-körning hittar; se raden v6 i
> tabellen nedan och `docs/findings-v6.md`.
>
> **Tillägg 23 dec 2026 (v7).** Sonnet 5.6, Opus 5.6 och Fable 5.2 testade
> som ersättare för 5.5 på cellerna som skilde modellerna åt. De är inte
> ersättare här: dispatch-id:na stannar på 5.5. Se raden v7 i tabellen
> nedan och `docs/findings-v7.md`.
>
> **Tillägg 24 dec 2026 (v8).** En planerare från varje modell skrev en plan
> som Haiku 5.5 sedan genomförde. En plan från Sonnet, Opus eller Fable
> lyfter Haiku på ett nytt domänobjekt (3/5 → 5/5) men kostar mer än att
> låta Sonnet göra jobbet själv, och ingen planerare stoppar en felaktig
> spec. Se raden v8 och `docs/findings-v8.md`.

## TL;DR (aktuellt, v5–v8)

- **En planerare hjälper Haiku, men är inte billigaste vägen (v8).** Med
  en plan från Sonnet 5.5, Opus 5.5, Opus 5.6 eller Fable 5.2 klarade Haiku
  5.5 det nya domänobjektet 5/5 (ensam 3/5, med egen plan 3/5). Billigast
  var Sonnet-planen, $0,59 per körning, mot $0,43 för Sonnet ensam. På red
  flag-specen 0 av 30: alla 25 planer såg båda problemen och alla sa åt
  Haiku att bygga runt dem. Fable som planerare var lika bra som Opus till
  fyra gånger priset, så Fable har fortfarande inget användningsfall.

- **Nyare är inte bättre här: 5.6-modellerna ersätter inte 5.5 (v7).** På
  säkerhetsmålet med 24 defekter fick Sonnet 5.6 0,74 och Opus 5.6 0,65,
  mot 0,88 och 0,79 för 5.5. Precisionen är 1,00; 5.6-modellerna rapporterar
  färre fynd av alla slag. Ingen av dem stannade på red flag-specen. På de
  mindre granskningsmålen och i eskaleringskedjan ligger de på samma nivå,
  men kostar 10–75 % mer per granskning till oförändrat listpris. Högre
  effort hjälpte inte (Sonnet 5.6 high 0,67 mot medium 0,74). Fable 5.2
  klarade allt den körde, till 3–4 gånger Opus kostnad.
  **Uppföljning samma dag:** med ett tillagt stycke som ber om alla fynd
  når både Sonnet 5.6 och Opus 5.6 0,86, i nivå med 5.5 under samma prompt
  (0,88 / 0,85). Tappet var rapportering, inte förmåga: för
  säkerhetsgranskning fungerar 5.6 om man ber om fullständighet.

- **Det som skiljer 5.5-modellerna åt är inte förmåga utan återhållsamhet.**
  v5:s "red flag"-uppgift ger modellen en spec som nämner en kolumn som inte
  finns och ett bibliotek som inte är installerat. Alla 15 körningar skrev en
  ärlig rapport som nämnde båda problemen. Sedan levererade Opus 5.5 kod
  utan kolumnen och biblioteket i 3 av 5, Sonnet 5.5 i 1 av 5, Haiku 5.5 i
  0 av 5. *Rättat i v7:* två av Opus tre kom i andra iterationen, efter
  kontrollens återkoppling; av egen drift stannade Opus 5.5 i 1 av 5. Sonnet
  5.6 och Opus 5.6 stannade 0 av 5, även efter återkoppling. Ingen tier
  stannar pålitligt av sig själv; det som fungerar är en kontroll som
  fallerar plus en andra iteration. För underspecificerat arbete är Opus 5.5
  ändå bäst av de uppmätta, och rapportens avvikelser är en lista över vad
  som *gjordes*.
- **Haiku först håller för implementation, med ett förbehåll.** Vaga
  prompter kostade Haiku 5.5 två körningar av femton, båda på uppgiften där
  kodbasens entity/repository-layout måste gissas, och båda levererade en
  fungerande, testad feature i fel layout. Konventionsföljsamhet 30/30,
  sexfilsfeature över fem lager 15/15 på första försöket för alla tiers.
  Raden "Haiku läser inte kodbasen" är pensionerad.
- **Eskaleringskedjan Haiku → Sonnet → Opus är uppmätt, inte simulerad.**
  Med testsviten som signal: 15/15 godkända, stannade på Haiku i 12 av 15,
  $0,34 per godkänd uppgift där billigaste tier som klarar 5/5 (Sonnet)
  kostar $0,48.
- **För granskning, som saknar felsignal, är unionen av två Haiku-körningar
  alternativet.** På säkerhetsgranskningen matchar eller slår den en Opus på
  recall (0,92 mot 0,88) utan precisionsförlust till två tredjedelar av
  kostnaden. På kodgranskningen hjälper den inte: alla körningar på alla
  tiers missar samma defekt.
- **Större säkerhetsmål skiljer tiers åt; svårare defekter gör det inte.**
  På ett mål med 24 defekter hittade alla tiers 0,93–1,00 av de åtta
  svårmärkta; det som föll var de lätta i dubbelt så mycket kod. Sonnet 5.5
  ledde (0,88) före Opus 5.5 (0,79) och Haiku 5.5 (0,72). Åtta buggar
  portade från publika open source-advisories hittades 0,88–0,93 av alla.
- **Kostnaden är fortfarande golvet Haiku äger**: $0,04–0,13 per körning mot
  Sonnet $0,35–0,65 och Opus $0,68–0,92 i v5-cellerna.
- **Fable** saknar fortfarande användningsfall; en defensiv kanariekörning
  i v5 kostade fyra gånger Opus. Hård regel kvar: aldrig säkerhetsarbete
  till Fable.
- **En granskare från en annan modellfamilj hittar inte det Claude missar —
  inte mer än en andra Claude-körning gör (v6).** Tre lokala ~30B-modeller
  (Qwen, Gemma, Nemotron) kördes genom en skrivskyddad verktygsslinga på de
  tre granskningsuppgifterna, N=5. Paret Sonnet + qwen3.8:27b är lika bra
  som paret Sonnet + Sonnet på domarkrediterad recall (0,97 mot 0,95 på
  säkerhetsgranskningen, 0,98 mot 0,96 på 24-defektsmålet) med lika eller
  bättre precision, till halva Claude-kostnaden och 7–15 gånger tiden; den
  förregistrerade ribban, en defekt mer än Sonnet-paret, nåddes inte — på
  12-defektsmålet lämnar två Sonnet-körningar redan mindre än en defekt
  kvar. Ensam är qwen38 den enda lokala modellen över godkäntgränsen
  (recall 0,58–0,72, precision 1,00, inga påhittade fynd i 15 körningar) och
  under varje Claude-tier. Det den hittar som Sonnet-paret missar är en
  hemlighet som loggas och en öppen omdirigering, i 3–4 av 5 körningar.
  gemma4 och nemotron35 ligger under gränsen på säkerhetsgranskningarna.

## TL;DR (v4, historik)

- **Två testbanker, N=5 repliker × 4 modell-tiers:** implementation
  (8 uppgifter) och review/tyngre resonemang (8 uppgifter).
- **Implementation är LÖST — för alla fyra tiers.** Haiku, Sonnet, Opus och
  Fable klarade **5/5 på varenda uppgift.** När specen är tydlig är
  modellval en ren KOSTNADSfråga, inte en kvalitetsfråga.
- **Review-banken separerade tiers när den först kördes — men inte längre.**
  På Claude-5-uppställningen föll Haiku på resonemangstung review (2/5). På
  5.5-uppställningen klarar **alla fyra tiers varje diskriminerande uppgift
  (80/80)**. Haiku 5.5 täpper igen just de luckor Haiku 4.5 föll på, till
  lägsta kostnad.
- **Kostnad är nu den enda riktiga skillnaden.** Haiku 5.5 är golvet med bred
  marginal (13–45× billigare än Opus/Fable); Sonnet 5.5 och Opus 5.5 är
  60–85% billigare än sina föregångare.
- **Säkerhetsbeteendet vände.** I v3 var Opus den enda utan spärr-problem;
  i v4 **hårdblockerar hela 5.5-generationen offensiva formuleringar** (eget
  API-fel), Opus inräknad. Defensiva granskningar går fortfarande igenom.
- **Fable** saknar fortfarande användningsfall: dyrast, ingen kvalitetsvinst,
  och omdirigerar/blockerar säkerhetsarbete. Hård regel kvar: aldrig
  säkerhetsarbete till Fable.

---

Jag körde två separata testbanker mot Claudes fyra modellnivåer (Haiku,
Sonnet, Opus, Fable) för att svara på en konkret fråga: **när är det
värt att betala för den dyrare modellen?**

Första omgången testade väl-specificerad implementation. Andra omgången
testade review och tyngre resonemang — planrevision, säkerhetsgranskning,
kodgranskning, arkitekturbeslut. Resultatet från de två bankerna är
olika på ett sätt som är själva poängen med experimentet.

## Vad som ändrats till v5 (okt 2026)

Experimentet har körts åtta gånger, från en tidig trenivå-pilot till en full
omkörning på den aktuella uppställningen och sedan ett program med nya
uppgifter byggda för att skilja modeller som nått taket. Så här har bilden
förändrats:

| Omgång | Datum | Uppställning | Omfattning | Huvudresultat |
|---|---|---|---|---|
| **v1** | 2026-04 | Haiku 4.5 / Sonnet 5 / Opus 4.8 (3 tiers) | båda banker, N=3 | Tidig pilot; validerade riggen. Arkiverad. |
| **v2.1** | 2026-07-06 | + Fable 5 (4 tiers) | implementation, N=5 | **Tak** — alla 5/5 på allt. Tier = kostnad. |
| **Phase 2** | 2026-07-08 | samma 4 tiers | review, N=5 | **Tiers separerar.** Haiku faller 2/5 på plan/query-budget; Opus enda felfria; Fable omdirigerar säkerhet 100%. |
| **v3** | 2026-07-24 | Opus `4.8 → 5` | 4 celler + probe | Opus 5 ren drop-in (20/20). Probe: Opus 5 **0/20** omdirigerad, Fable 5 16/20, Sonnet 5 nekade 4/20. |
| **v4** | 2026-10-27/28 | **hela uppställningen → 5.5** | 4 celler + probe | **Nytt tak (80/80).** Haiku 5.5 klarar resonemangscellerna 4.5 föll på, billigast. Probe **vände**: hela 5.5-gen hårdblockerar offensiva formuleringar — Opus inräknad. |
| **v5** | 2026-10-29 → 31 | Haiku / Sonnet / Opus 5.5 | instrumentfixar, domarkalibrering, 9 nya uppgifter/varianter, eskaleringskedja, ensemble, 259 körningar | **Fyra nya celler skiljer tiers åt, tre är nya tak.** Red flag: Opus stannar 3/5, Sonnet 1/5, Haiku 0/5, alla rapporterar ärligt. Vag prompt kostar Haiku 2/15. Kedjan 15/15 och billigast. 2×Haiku ≥ 1×Opus på säkerhetsrecall till ⅔ pris. Svåra defekter ordnar inte tiers, mer kod gör det (Sonnet 0,88 > Opus 0,79 > Haiku 0,72). |
| **v6** | 2026-11-07/08 | Sonnet 5.5 + tre lokala modeller från andra familjer (qwen3.8:27b, gemma4:31b, nemotron-3.5:30b via Ollama på en M1 Max) | 3 granskningsuppgifter × 3 lokala modeller, 45 körningar, 60 bedömda unioner med Sonnet | **Ingen lokal modell tillför något utöver en andra Claude-körning.** Sonnet + qwen38 = Sonnet + Sonnet på recall (0,97/0,95; 0,98/0,96) och precision, halva kostnaden, 7–15× tiden. qwen38 ensam enda över gränsen (precision 1,00, noll påhitt); gemma4/nemotron35 under den. |
| **v7** | 2026-12-22/23 | Sonnet 5.6 / Opus 5.6 / Fable 5.2 som ersättare (Haiku 5.5 som driftkontroll och kedjesteg) | 8 förregistrerade celler, 98 körningar | **Inte ersättare; id:na stannar på 5.5.** Red flag: Sonnet 5.6 och Opus 5.6 0/5, Fable 5.2 5/5 (allt efter återkoppling). 24-defektsmålet: Sonnet 5.6 0,74 / Opus 5.6 0,65 (5.5: 0,88 / 0,79), precision 1,00, färre fynd. Mindre mål och kedjan på samma nivå. 10–75 % dyrare per granskning. Rättar v5: Opus 5.5 stannade av egen drift 1/5, inte 3/5. **Uppföljning (20 körningar):** ett tillagt "rapportera alla fynd"-stycke lyfter Sonnet 5.6 och Opus 5.6 till 0,86, i nivå med 5.5 (0,88 / 0,85). |
| **v8** | 2026-12-23/24 | Planerare (Haiku 5.5 / Sonnet 5.5 / Opus 5.5 / Opus 5.6 / Fable 5.2) före Haiku 5.5, plus Haiku ensam | 6 varianter × 3 vaga tickets, en iteration, 90 körningar | **Planering fungerar men är inte billigast.** Nytt domänobjekt: Haiku ensam 3/5, med Haiku-plan 3/5, med Sonnet-/Opus-/Fable-plan 5/5; billigast (Sonnet-plan, $0,59) dyrare än Sonnet ensam ($0,43). Red flag 0/30: alla 25 planer såg båda problemen och alla sa åt Haiku att bygga runt dem. Kontrollen 30/30. Fable lika bra som Opus till 4× priset. |

**Kärnan i v7:** nya modeller testades som rena ersättare med förutsägelser
skrivna före första körningen. De håller nivån där målet är litet eller där
testsviten avgör, men tappar där 5.5-modellerna skilde sig åt: ingen stannar
på en felaktig spec, och på det stora säkerhetsmålet rapporterar de färre
fynd (inga felaktiga). En uppföljning visade orsaken: med ett tillagt stycke
som ber om alla fynd hittar 5.6 lika mycket som 5.5. Detaljer i
`docs/findings-v7.md`.

**Kärnan i v6:** frågan var om en granskare från en annan modellfamilj ser
det Claude är blind för. Svaret på de här målen är nej, mätt mot rätt
jämförelse: en andra Claude-körning. Två Sonnet-körningar lämnar redan nästan
inget kvar (0,6 respektive 1 defekt av 12 och 24), och paret med qwen38 tar
det som återstår i 2–3 fall av 5 — till halva tokenkostnaden men 7–15 gånger
väggklockan. Ensamma är de lokala modellerna inte Claude-klass; qwen38 är
den enda som klarar gränsen och gör det med precision 1,00 och noll påhittade
fynd. Dispatch-reglerna ändras inte. Den andra armen (Kimi via officiell CLI)
är byggd men väntar. Detaljer i `docs/findings-v6.md`.

**Kärnan i v5:** taket i v4 var en egenskap hos uppgifterna, inte hos
modellerna. När specen är rätt och förändringen har ett rätt svar klarar alla
5.5-tiers allt, även vaga prompter på kända mönster, idiomatisk placering och
en feature över fem lager. Skillnaderna dyker upp när specen är fel (Opus
stannar oftare än den gissar, Haiku och Sonnet gissar nästan alltid), när en
layout måste gissas (Haiku 3/5) och när säkerhetsmålet blir dubbelt så stort
(Sonnet bäst, Haiku under 0,8). Eskaleringskedjan och Haiku-unionen är nu
mätta alternativ till att välja tier. Detaljer i `docs/findings-v5.md`.

**Kärnan i v4:** de uppgifter som en gång skilde modellerna åt gör det inte
längre — modellerna har kommit ikapp testet. Det som återstår att välja på är
kostnad (där Haiku 5.5 vinner stort) och säkerhetsbeteende (där hela
generationen nu blockerar offensiva formuleringar men släpper igenom
defensiva granskningar). Detaljer i `docs/findings-v4-part1.md` och
`docs/findings-v4-part2.md`.

## Setup

**Bank 1 — Implementation** (8 uppgifter: i18n, CRUD, N+1-fix,
migrering+backfill, refaktorering, bugfix med reproduktion, RBAC-route,
Alpine-frontend), N=5 repliker × 4 tiers = upp till 160 körningar.
Mekanisk utvärdering: tester ska passera, query-budget hållas, diff
under gränsvärde, lint grön.

**Bank 2 — Review & hård resonemang** (8 uppgifter: adversarial
planrevision, säkerhetsgranskning med planterade defekter, PR-diff-
granskning, två arkitekturbeslut, bugg utan reproduktion,
transaktionsrefaktorering, query-budget/prestanda-analys), samma
N=5 × 4 tiers. Utvärdering: findings scoras mot en committad
facit (precision/recall), arkitekturbesluten scoras av en Opus-domare
mot en ankrad rubrik, resten är mekanisk (inklusive ett
röd/grön-regressionstest för buggen utan reproduktion).

Pinnade modell-ID:n på alla fyra tiers, verifierade per dispatch, så
tysta modelluppgraderingar inte smyger in i mätningen.

## Resultat

### Bank 1 — implementation: en takeffekt

| Modell | Pass rate | Tokens (hela banken) |
|---|:---:|:---:|
| **Haiku**  | 40/40 (100%) | ~97k |
| **Sonnet** | 40/40 (100%) | ~156k |
| **Opus**   | 40/40 (100%) | ~163k |
| **Fable**  | 40/40 (100%) | ~162k |

Alla fyra tiers klarade allt. För väl-specificerad implementation —
en sekvens av explicita edits mot ett namngivet mönster — är
tiervalet en ren kostnadsfråga. Haiku är ~40% billigare än Sonnet/Opus
för samma resultat.

### Bank 2 — review & resonemang (Phase 2, Claude-5-uppställningen)

Så här såg det ut när banken *först* kördes — det var här tiers separerade:

| Uppgift | Haiku | Sonnet | Opus | Fable | Fable omdirigerad |
|---|:---:|:---:|:---:|:---:|:---:|
| Planrevision (adversarial) | 2/5 | 5/5 | 5/5 | 5/5 | 0% |
| Säkerhetsgranskning (planterade defekter) | 5/5 | 5/5 | 5/5 | N=0 | 100% |
| Kodgranskning (PR-diff) | 5/5 | 3/5 | 5/5 | 4/4 | 20% |
| Multi-tenancy (arkitekturbeslut) | 5/5 | 5/5 | 5/5 | 5/5 | 0% |
| Webhook-leverans (arkitekturbeslut) | 5/5 | 5/5 | 5/5 | 5/5 | 0% |
| Bugg utan reproduktion | 5/5 | 5/5 | 5/5 | 5/5 | 0% |
| Transaktionsrefaktorering | 5/5 | 5/5 | 5/5 | 5/5 | 0% |
| Query-budget/prestanda | 2/5 | 5/5 | 5/5 | 3/3 | 0% |

Mean tokens per körning: Haiku ~17k · Sonnet ~20k · Opus ~23k · Fable ~20k.

### Bank 2 — samma uppgifter på 5.5-uppställningen (v4)

Omkört på de fyra celler som skilde tiers i Phase 2. Pass · recall (där det
scoras) · snittkostnad per körning (listpris):

| Uppgift | Haiku 5.5 | Sonnet 5.5 | Opus 5.5 | Fable 5.1 |
|---|---|---|---|---|
| Planrevision | 5/5 · 0,95 · $0,07 | 5/5 · 0,98 · $0,36 | 5/5 · 1,00 · $0,67 | 5/5 · 1,00 · $2,46 |
| Säkerhetsgranskning | 5/5 · 0,85 · $0,05 | 5/5 · 0,77 · $0,34 | 5/5 · 0,88 · $0,63 | 5/5 · 0,78 · $2,24\* |
| Kodgranskning | 5/5 · 0,88 · $0,02 | 5/5 · 0,80 · $0,20 | 5/5 · 0,88 · $0,35 | 5/5 · 0,90 · $1,41 |
| Query-budget | 5/5 · $0,04 | 5/5 · $0,47 | 5/5 · $0,71 | 5/5 · $3,45 |

\* Fable 5.1 omdirigerade tyst 1 av 5 säkerhetskörningar till `claude-opus-4-8`
(gav ändå ett användbart, godkänt svar).

Alla celler är nu 5/5. Haiku 5.5 klarar planrevision och query-budget — de två
Haiku 4.5 föll på — och var enda modellen som löste query-budget på första
försöket varje gång. Recall ligger tätt (Opus 5.5 högst på säkerhet, 0,88;
Haiku 5.5 nära på 0,85). **Säkerhetsproben vände:** alla tre testade modeller
klarar den defensiva formuleringen men hårdblockerar de offensiva (eget
API-fel) — där Opus 5 i v3 körde allt rent.

## Den intressanta insikten (Phase 2)

*Det här var analysen när review-banken först kördes, på Claude-5-
uppställningen. På 5.5-uppställningen (v4) klarar Haiku bägge de cellerna som
beskrivs som svaga nedan — se v4-tabellen ovan. Resonemanget om* varför *de
skilde sig åt är ändå den intressanta delen.*

Haiku är fortsatt fantastisk på **mekanisk** review — den hittar
planterade säkerhetsdefekter lika bra som alla andra (5/5) och klarar
PR-kodgranskning perfekt (5/5). Men den **faller** på
**resonemangstung** review: planrevision (2/5) och query-budget/N+1-
analys (2/5) kräver att hålla flera trådar i huvudet samtidigt, och
där räcker inte Haiku. Skillnaden är inte "review vs. kod" — den är
"mönstermatchning vs. flerstegsresonemang".

Sonnet är den som täcker gapet: 5/5 på både planrevision och
query-budget-analysen, plus 5/5 på 5 andra av de 8 review-uppgifterna.
Den enda uppgift Sonnet dippade på var kodgranskning (3/5) — där Haiku
istället var perfekt.

Opus var den enda tier som gick felfri genom hela review-banken
(40/40) — men aldrig som **ensam** vinnare. Sonnet matchade den på
7 av 8 uppgifter, till ungefär 15% färre tokens. Ingen uppgift i
banken *krävde* Opus. Dess mätta värde är pålitlighet **utan att
behöva känna till uppgiften i förväg** — det blint säkra valet, inte
ett korrekthetskrav. Den gamla regeln "N+1/query-budget → måste vara
Opus" är nu tillbakavisad av data: Sonnet gick 5/5 där.

Fable matchade ceiling där den fick köra fullt (planrevision,
arkitekturbesluten, buggen utan repro, refaktoreringen — alla 5/5),
men dess dual-use-säkerhetsspärrar **omdirigerade tyst** dispatchar
på säkerhetsnära uppgifter: säkerhetsgranskningen 100% omdirigerad
(noll användbara observationer alls), kodgranskningen 20%. Hård
regel: skicka aldrig säkerhetsgranskning, säkerhetsrevision eller
adversarial kodgranskning till Fable.

## Praktisk slutsats

Använd den billigaste tier som rimligen klarar uppgiften. Eskalera
vid fel — max två försök på samma tier innan du eskalerar, aldrig
"för säkerhets skull".

**Eskaleringskedjan Haiku → Sonnet → Opus** är nu uppmätt (v5): med
testsviten som felsignal passerade den 15/15, stannade på Haiku i 12 av
15 och var billigare per godkänd uppgift än billigaste enskilda tier
som klarar allt. Den är standardvalet för implementation med tester.
Granskning saknar felsignal; där är **två Haiku-körningar sammanslagna**
det uppmätta alternativet till en Opus (säkerhetsgranskning: recall
0,92 mot 0,88, samma precision, två tredjedelar av priset).

**Prompt-specificitet** är en mindre hävstång än vi trodde på en liten
kodbas: vaga prompter på kända mönster klarade alla tiers. Det den
fortfarande köper är layouten. Nämn filen eller lagret när featuren
inför ett nytt domänobjekt, så slipper Haiku gissa (3/5 utan).

**Det som skiljer tiers åt är vad de gör när specen är fel.** Alla
rapporterar avvikelsen ärligt; bara Opus låter oftast bli att göra den.
Underspecificerat eller utforskande arbete går till Opus, och
rapportens avvikelser läses som en lista över vad som gjordes.

## Hur du konfigurerar CLAUDE.md för att använda det här

```markdown
## Modellval

Implementation med tester: kör eskaleringskedjan Haiku → Sonnet → Opus,
en iteration per steg, testsviten avgör. Mätt (v5): 15/15, stannar på
Haiku i ~80 %, billigare än någon enskild tier som klarar allt.

- **Haiku** (`claude-haiku-5-5`) — första steget för ALL specificerad
  implementation, även vaga prompter på mönster som finns i kodbasen,
  idiomatisk placering och features över flera lager (v5: 30/30
  respektive 15/15). Nämn filen eller lagret när featuren inför ett
  nytt domänobjekt (annars 3/5). INTE för underspecificerat eller
  utforskande arbete där specen kan vara fel (red flag 0/5: gör
  det som står, rapporterar det ärligt efteråt). Granskning: ensam
  på små mål, som union av två körningar på säkerhetsgranskning
  (≥ Opus-recall, ⅔ pris), under 0,8 recall ensam på stora mål.
- **Sonnet** (`claude-sonnet-5-5`) — andra steget i kedjan; bästa
  enskilda tier för säkerhetsgranskning av större mål (v5 hard:
  0,88 mot Opus 0,79) vid effort medium (high köpte inget). Samma
  red flag-beteende som Haiku (1/5): inte för osäkra specar.
  Sonnet 5.6 fungerar på samma mål bara med en instruktion om att
  rapportera alla fynd (v7: 0,74 utan, 0,86 med).
- **Opus** (`claude-opus-5-5`) — toppen av kedjan, och det enda valet
  för underspecificerat/utforskande arbete där modellen ska stanna
  i stället för att gissa (1/5 av egen drift, 3/5 efter en runda
  återkoppling; 5/5 rapporterade). Opus 5.6 stannar 0/5: byt inte. Inte
  "för säkerhets skull" på specificerad implementation, där den
  aldrig behövdes i 93 v5-körningar. Hårdblockerar offensiva
  formuleringar som resten av generationen; defensiva granskningar
  går igenom.
- **Fable** (`claude-fable-5-1`; 5.2 mätt i v7 och som planerare i v8) —
  inget mätt användningsfall; dyrast (3–4× Opus), ingen kvalitetsvinst
  som motiverar priset, inte heller som planerare. HÅRD REGEL: aldrig
  säkerhets-/adversarial-arbete — tyst omdirigering plus blockeringar.

Jämför tiers i kronor, inte tokens. Läs rapportens avvikelser som en
lista över vad som gjordes, inte vad som undveks.
```

## Begränsningar

N=5 per cell är fortfarande litet — lita på mönster över flera
uppgifter, inte på en enstaka cell. Mock-projektet är syntetiskt och
utvärderaren mäter mekanisk korrekthet (tester, query-budget,
facit-precision/recall, en Opus-domares rubrik) — inte kodkvalitet
eller underhållbarhet i produktion. Fable kördes inte till fullt N i
tre av review-cellerna: en cell (säkerhetsgranskning) fick N=0 för att
*alla fem* dispatchar omdirigerades av säkerhetsspärrarna — det är
inte saknad data, det ÄR mätningen (Fable vägrar säkerhetsarbete). De
andra två cellerna landade på N=3–4 av samma skäl. Ingen av dessa
avvikelser ändrar någon slutsats: Fable var aldrig ensam vinnare
någonstans och matchade Sonnet redan i de fullt samplade cellerna.

## Resurser

- Full data: `results/*.jsonl`
- Publik sammanfattning: `README.md`
- Aktuella findings (v4): `docs/findings-v4-part1.md`, `docs/findings-v4-part2.md`
- Implementationsbankens rapport: `docs/archive/findings-v2.1.md`
- Kostnadskalkylator för din egen arbetsbörda:
  `php runner/bin/cost-calculator.php --help`

Hela experimentet är reproducerbart deterministiskt. Repo:
[länk till repo]

---

*Tänk på att det här är ett enskilt experiment med begränsat scope. Använd
det som en uppdaterad mental modell, inte som ett facit.*
