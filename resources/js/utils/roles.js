/**
 * Rolurile din documentul „Agentic E-commerce” (Funcționalități Agentice), așa cum apar în fila Roluri a Analistului BI.
 * Nu calculează nimic: adună cifrele și rapoartele care există deja în Analytics și în galeria de prompturi.
 * Intră doar rolurile cu cifre sau rapoarte în Analist BI (Strategul de Marketing și Creatorul de Conținut lucrează în
 * Analist Marketing, Profil de Brand și Pagini) și doar rândurile livrate ale documentului.
 *
 * Card: { ep: endpoint, key: cheie din `kpis` (valoare `current`, comparație `previous`) sau path/prev: căi explicite,
 *         label, format: number | currency | percent, inverse: true când mai puțin e mai bine }.
 * Rând cu date: { text, tab: fila din Analytics, show: blocurile filei afișate pe rând (ex. ['menu'], ['funnel:checkout']),
 *                 page: pagina deschisă direct în fila Pagini, prompt: promptul din galerie pentru Chat BI (altfel textul rândului) }.
 *                 Cheile `show` sunt cele din `only` ale fiecărei file (vezi utils/blocks.js).
 * Întrebare: { text, prompt: titlul din galerie } | { text, role: alt rol } | { text, href: pagină CMS }.
 */
export const ROLES = [
    {
        key: 'catalog',
        number: 3,
        eyebrow: 'Catalog și ofertă comercială',
        name: 'Manager de Catalog',
        headline: 'Un portofoliu de produse care vinde',
        subline: 'Structura catalogului și fișele de produs.',
        owns: 'Catalogul: cum îl găsesc clienții, ce conține, cât câștigă magazinul din el și ce găsesc clienții pe fișe.',
        categories: ['Manager de Catalog'],
        main: null,
        responsibilities: [
            {
                title: 'Descoperirea produselor',
                outcome: 'Clienții ajung ușor la produse: meniul, căutarea, filtrele, prima pagină și ordinea în categorie.',
                cards: [
                    { ep: 'search', key: 'click_rate', label: 'Căutări cu click pe un rezultat', format: 'percent' },
                    { ep: 'search', key: 'no_results_rate', label: 'Căutări fără rezultate', format: 'percent', inverse: true },
                    { ep: 'ux', path: 'behavior.menu.usage_rate', label: 'Vizite în care s-a folosit meniul', format: 'percent' },
                ],
                items: [
                    { text: 'Îi ajută meniul pe clienți să găsească?', tab: 'ux', show: ['menu'] },
                    { text: 'Găsesc clienții ce caută în bara de căutare?', tab: 'search', show: ['terms', 'reform'] },
                    { text: 'După ce filtrează clienții produsele', tab: 'ux', show: ['filters'] },
                    { text: 'Care secțiuni de pe prima pagină duc clienții la produse', tab: 'pages', page: '/', show: ['bands'], prompt: 'Duce prima pagină vizitatorii la produse?' },
                    { text: 'Câți pleacă din categorie fără să deschidă vreun produs', tab: 'funnels', show: ['funnel:category_to_cart'] },
                    { text: 'Ce produse merită mutate mai sus în categorie', tab: 'products', show: ['list'], prompt: 'Ce produse merită mutate mai sus în categorie' },
                ],
            },
            {
                title: 'Structura catalogului',
                outcome: 'Oferta potrivită: categorii, stoc, ce merge și ce stă, ce lipsește, asocieri și pachete.',
                cards: [],
                items: [
                    { text: 'Produse care atrag, dar nu vând', tab: 'products', show: ['ranking:low_performers'] },
                    { text: 'Ce trebuie readus urgent pe stoc', tab: 'products', show: ['ranking:awaited'] },
                    { text: 'Cât vând recomandările de pe fișă', tab: 'recommendations', show: ['verdict', 'attributed', 'table:block'] },
                    { text: 'Vânzări pierdute din căutări fără rezultat', tab: 'search', show: ['zero'], prompt: 'Vânzări pierdute din căutări fără rezultat' },
                    { text: 'La ce preț ar cumpăra clienții', tab: 'events', show: ['event:price_alert_signup'], prompt: 'La ce preț ar cumpăra clienții' },
                    { text: 'Stoc care stă: de promovat sau de lichidat', prompt: 'Stocuri: Stoc Fără Mișcare (Dead Stock)' },
                    { text: 'Ce produse se cumpără des împreună și nu sunt încă asociate', prompt: 'Produse: Produse Cumpărate Împreună (Cross-sell)' },
                    { text: 'Ce cer clienții și nu ai în catalog', prompt: 'Conversie: Căutări Interne pe Site' },
                ],
            },
            {
                title: 'Analiza financiară',
                outcome: 'Știi unde faci banii și unde îi pierzi: venit, marjă, branduri, promoții.',
                cards: [],
                items: [
                    { text: 'Ce categorii trag vânzările acum', prompt: 'Vânzări: Produs și Categorie' },
                    { text: 'Profitabilitatea pe categorii', prompt: 'Vânzări: Profitabilitate pe Categorii' },
                    { text: 'Cifrele fiecărui produs: vânzări, stoc și cerere', tab: 'products', show: ['ranking:top_revenue'] },
                ],
            },
        ],
    },
    {
        key: 'campaigns',
        number: 5,
        eyebrow: 'Atragere trafic pe site',
        name: 'Manager de Campanii',
        headline: 'Landing page-uri de campanie, create cu AI',
        subline: 'Campanii pe ocazii, de la plan la rezultat.',
        owns: 'Rezultatul campaniilor față de obiectiv.',
        categories: ['Manager de Campanii'],
        main: null,
        responsibilities: [
            {
                title: 'Urmărire',
                outcome: 'Ce a mers și ce nu: promoții, vouchere.',
                cards: [],
                items: [
                    { text: 'Ce aduc campaniile: venit la 1 leu cheltuit (ROAS) și cost pe comandă', tab: 'acquisition', show: ['campaigns'] },
                    { text: 'Văd clienții promoțiile?', tab: 'ux', show: ['bands'], prompt: 'Văd clienții promoțiile?' },
                    { text: 'Funcționează voucherele?', tab: 'events', show: ['event:voucher_applied', 'event:voucher_failed'], prompt: 'Vânzări: Raport Vouchere și Discounturi' },
                ],
            },
        ],
    },
    {
        key: 'conversion',
        number: 6,
        eyebrow: 'Conversie',
        name: 'Analist de Conversie',
        headline: 'Vizitatorii devin cumpărători',
        subline: 'Unde se pierd cumpărătorii până la comandă.',
        owns: 'Rata de conversie.',
        categories: ['Analist de Conversie', 'Analist de Conversie Tehnică'],
        main: { ep: 'overview', key: 'conversion_rate', label: 'Rata de conversie', format: 'percent' },
        responsibilities: [
            {
                title: 'Drumul spre comandă',
                outcome: 'Unde se pierd cumpărătorii: pași, drumuri, blocaje.',
                cards: [
                    { ep: 'traffic', key: 'bounce_rate', label: 'Rata de respingere', format: 'percent', inverse: true },
                    { ep: 'ux', key: 'rage_clicks', label: 'Clickuri repetate nervos', format: 'number', inverse: true },
                ],
                items: [
                    { text: 'La ce pas pierzi cumpărătorii', prompt: 'Conversie: Analiză Funnel de Conversie' },
                    { text: 'Pe ce drum ajung clienții la comandă', tab: 'funnels', show: ['funnel:visit_to_purchase', 'funnel:product_to_purchase', 'funnel:search_to_purchase'] },
                    { text: 'Unde se blochează și se enervează vizitatorii', tab: 'ux', show: ['rage'] },
                ],
            },
            {
                title: 'Coș și checkout',
                outcome: 'De ce nu se termină comenzile: coș, plată, transport, erori.',
                cards: [
                    { ep: 'overview', key: 'cart_abandonment_rate', label: 'Abandon coș', format: 'percent', inverse: true },
                    { ep: 'sales', key: 'abandoned_carts_value', label: 'Valoarea vizitelor cu coș fără comandă', format: 'currency', inverse: true },
                    { ep: 'funnels', path: 'checkout_errors.attempts', label: 'Comenzi respinse la trimitere', format: 'number', inverse: true },
                ],
                items: [
                    { text: 'Câți bani rămân în coșuri abandonate', tab: 'sales', show: ['carts', 'no_reminder'] },
                    { text: 'Analiza coșurilor abandonate', prompt: 'Conversie: Coșuri Abandonate' },
                    { text: 'Unde eșuează plățile', prompt: 'Logistica: Metode de Plată' },
                    { text: 'La ce pas din checkout renunță clienții', tab: 'funnels', show: ['funnel:checkout_steps', 'funnel:checkout'] },
                    { text: 'Ce erori îi opresc pe clienți din comandă', tab: 'funnels', show: ['errors'] },
                ],
            },
            {
                title: 'Mobil și tehnologie',
                outcome: 'Un site care nu pierde clienți pe niciun aparat: mobil, sistem, ecran.',
                cards: [],
                items: [
                    { text: 'Pierzi clienți pe mobil?', tab: 'traffic', show: ['technology:os', 'technology:screen'], prompt: 'Pierzi clienți pe mobil?' },
                    { text: 'Cumpără mai ușor cei care revin?', tab: 'retention', show: ['customers'], prompt: 'Cumpără mai ușor cei care revin?' },
                ],
            },
        ],
    },
    {
        key: 'consultant',
        number: 7,
        eyebrow: 'Asistență vânzări clienți',
        name: 'Consultant Clienți',
        headline: 'Un asistent pe site, non-stop',
        subline: 'Ajută clientul să aleagă și să cumpere.',
        owns: 'Comenzi venite din conversațiile cu asistentul.',
        categories: [],
        main: { ep: 'overview', path: 'channels.assistant.current.orders', prev: 'channels.assistant.previous.orders', label: 'Comenzi din conversațiile cu asistentul', format: 'number' },
        responsibilities: [
            {
                title: 'Comenzi din conversații',
                outcome: 'Clientul găsește produsul, cumpără mai mult și află singur unde e comanda.',
                cards: [
                    { ep: 'overview', path: 'channels.assistant.current.clicks', prev: 'channels.assistant.previous.clicks', label: 'Clickuri pe produsele propuse de asistent', format: 'number' },
                    { ep: 'overview', path: 'channels.assistant.current.revenue', prev: 'channels.assistant.previous.revenue', label: 'Venit din comenzile asistentului', format: 'currency' },
                ],
                items: [
                    { text: 'Câți ajung de la asistent la comandă', tab: 'funnels', show: ['funnel:assistant_to_purchase'] },
                ],
            },
        ],
    },
    {
        key: 'retention',
        number: 8,
        eyebrow: 'Retenție clienți',
        name: 'Manager de Retenție',
        headline: 'Clienții cumpără din nou',
        subline: 'Aduce clienții înapoi la a doua comandă.',
        owns: 'Rata de recumpărare.',
        categories: ['Manager de Retenție'],
        main: { ep: 'retention/customers', key: 'repurchase_rate', label: 'Rata de recumpărare', format: 'percent' },
        responsibilities: [
            {
                title: 'Cine sunt clienții',
                outcome: 'Valoroși, pe cale să plece, pierduți: fiecare grup, alt mesaj.',
                cards: [
                    { ep: 'retention/customers', key: 'new_customers', label: 'Clienți noi', format: 'number' },
                    { ep: 'retention/customers', key: 'returning_customers', label: 'Clienți reveniți', format: 'number' },
                    { ep: 'retention/customers', key: 'returning_customers_revenue', label: 'Venit de la clienții reveniți', format: 'currency' },
                ],
                items: [
                    { text: 'Cine sunt clienții cei mai valoroși', tab: 'retention', show: ['top'], prompt: 'Clienți: Segmentare RFM' },
                    { text: 'Câți clienți rămân după 30, 60 și 90 de zile', tab: 'retention', show: ['cohorts'], prompt: 'Clienți: Analiză Cohortă Retenție' },
                    { text: 'Cât valorează un client în timp', tab: 'retention', show: ['ltv'], prompt: 'Clienți: Valoarea pe Viață a Clientului (CLV)' },
                    { text: 'Ce clienți pierzi', prompt: 'Clienți: Clienți Inactivi – Risc Churn' },
                    { text: 'Cât aduc clienții noi față de cei fideli', prompt: 'Clienți: Clienți Noi vs. Recurenți' },
                ],
            },
            {
                title: 'Aduși înapoi',
                outcome: 'Clientul cumpără din nou: newsletter, coș abandonat, favorite, reamintiri.',
                cards: [
                    { ep: 'sales', path: 'abandoned_carts.current.recovered', prev: 'abandoned_carts.previous.recovered', label: 'Coșuri recuperate', format: 'number' },
                    { ep: 'sales', path: 'abandoned_carts.current.recovery_rate', prev: 'abandoned_carts.previous.recovery_rate', label: 'Rata de recuperare a coșurilor', format: 'percent' },
                    { ep: 'acquisition', path: 'leads.totals.newsletter_signup.current', prev: 'leads.totals.newsletter_signup.previous', label: 'Abonări la newsletter', format: 'number' },
                ],
                items: [
                    { text: 'Câte coșuri abandonate recuperezi', tab: 'sales', show: ['carts', 'reminder', 'recovery_time', 'automation'] },
                    { text: 'Aduc emailurile comenzi?', tab: 'acquisition', show: ['channels'], prompt: 'Aduc emailurile comenzi?' },
                    { text: 'Când și dacă vine a doua comandă', prompt: 'Clienți: Rata de Revenire la Cumpărare' },
                    { text: 'Produse salvate la favorite, de reamintit', prompt: 'Produse: Wishlist și Produse Favorite' },
                    { text: 'Cum răspund clienții la mesajele automate', href: '/automations/program' },
                ],
            },
            {
                title: 'Fidelitate și mulțumire',
                outcome: 'Clienți care rămân: păreri după cumpărare, puncte de fidelitate.',
                cards: [],
                items: [
                    { text: 'Cât de mulțumiți sunt clienții (recenzii trimise)', tab: 'events', show: ['event:review_submitted'], prompt: 'Clienți: Recenzii și Satisfacție Produse' },
                ],
            },
        ],
    },
    {
        key: 'bi',
        number: 9,
        eyebrow: 'Analiză financiară',
        name: 'Analist BI',
        headline: 'Decizii pe cifre, nu pe intuiție',
        subline: 'Vânzări, canale, costuri și prognoze.',
        owns: 'Partea financiară: cât vinzi, din ce canale, cât te costă și ce urmează.',
        categories: ['Analist BI'],
        main: { ep: 'overview', key: 'revenue', label: 'Venituri', format: 'currency' },
        responsibilities: [
            {
                title: 'Vânzări',
                outcome: 'Cum am mers, cu explicații: comenzi, încasări, produse, clienți, coș mediu.',
                cards: [
                    { ep: 'sales', key: 'orders_count', label: 'Comenzi', format: 'number' },
                    { ep: 'sales', key: 'aov', label: 'Valoarea medie a comenzii', format: 'currency' },
                    { ep: 'sales', key: 'new_customers', label: 'Clienți noi', format: 'number' },
                    { ep: 'acquisition', key: 'revenue_per_session', label: 'Venit pe vizită', format: 'currency' },
                ],
                items: [
                    { text: 'Cum merg vânzările azi, săptămâna asta, luna asta', tab: 'sales', show: ['trend', 'compare'] },
                    { text: 'Comenzile și încasările, zi cu zi', prompt: 'Vânzări: Raport Venituri Zilnic / Lunar' },
                    { text: 'Luna pe o pagină: 7 cifre esențiale', prompt: 'Financiar: Dashboard Executiv Lunar' },
                    { text: 'Încotro merge magazinul în ultimele 6 luni', prompt: 'Financiar: Evoluție Strategică 6 Luni' },
                    { text: 'Cât cumpără un client pe comandă', prompt: 'Vânzări: AOV – Valoare Medie Comandă' },
                    { text: 'Cât de bine convertesc paginile de categorie și de produs', role: 'catalog' },
                    { text: 'Cât aduc promoțiile și voucherele', role: 'campaigns' },
                    { text: 'Revin clienții după prima comandă?', role: 'retention' },
                ],
            },
            {
                title: 'Canale',
                outcome: 'Ce canale aduc cumpărători, nu doar vizite.',
                cards: [
                    { ep: 'acquisition', key: 'sessions', label: 'Vizite', format: 'number' },
                    { ep: 'acquisition', key: 'conversion_rate', label: 'Rata de conversie a vizitelor', format: 'percent' },
                ],
                items: [
                    { text: 'De unde vin vizitele și vânzările', tab: 'acquisition', show: ['channels', 'new_users'] },
                    { text: 'Cât aduc vizitele directe și alte site-uri', tab: 'traffic', show: ['sources'], prompt: 'Cât aduc vizitele directe și alte site-uri' },
                ],
            },
            {
                title: 'Costuri',
                outcome: 'Cât rămâne: cost pe comandă și costul mărfii.',
                cards: [],
                items: [
                    { text: 'Cât te costă o comandă din reclame: cost, venit la 1 leu cheltuit (ROAS), cost pe comandă', tab: 'acquisition', show: ['campaigns'], prompt: 'Cât te costă o comandă din reclame' },
                ],
            },
            {
                title: 'Ce urmează',
                outcome: 'Decizii pe cifre: probleme, oportunități, alerte.',
                cards: [],
                items: [
                    { text: 'Ce trebuie să știe conducerea săptămâna asta', prompt: 'Ce trebuie să știe conducerea săptămâna asta' },
                    { text: 'Rezumatul zilei', prompt: 'Rezumatul zilei' },
                    { text: 'Sfera interesului: ce caută lumea și ce lipsește', tab: 'interests' },
                ],
            },
        ],
    },
]

export const roleByKey = (key) => ROLES.find((role) => role.key === key) ?? null

/** Valoarea de la o cale „a.b.c” dintr-un răspuns, sau null. */
export function pick(source, path) {
    return path.split('.').reduce((value, part) => (value == null ? null : value[part]), source) ?? null
}

/** Valoarea curentă și cea de comparație ale unui card. */
export function cardValues(card, data) {
    const current = card.path ? pick(data, card.path) : pick(data, `kpis.${card.key}.current`)
    const previous = card.path ? (card.prev ? pick(data, card.prev) : null) : pick(data, `kpis.${card.key}.previous`)

    return { current, previous }
}
