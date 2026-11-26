<?php

namespace Concept24\NovaAiReport\Database\Seeders;

use Concept24\NovaAiReport\Models\Prompt;
use Illuminate\Database\Seeder;

class AiReportPromptSeeder extends Seeder
{
    public function run(): void
    {
        $prompts = [

            // ═══════════════════════════════════════════
            // 1. VÂNZĂRI & VENITURI
            // ═══════════════════════════════════════════

            [
                'title'       => 'Vânzări: Raport Venituri Zilnic / Lunar',
                'content'     => "Generează raportul de venituri pentru ultimele 30 de zile. Include:\n1. Evoluție zilnică a veniturilor — grafic line\n2. Total venituri, număr comenzi și AOV — scalare cu comparație față de perioada anterioară\n3. Venituri pe zi a săptămânii (luni–duminică) — grafic bar\n\nRON, 2 zecimale. Sursa principală: site_orders (comenzi finalizate).",
                'sort_order'  => 10,
            ],
            [
                'title'       => 'Vânzări: Produs și Categorie',
                'content'     => "Analizează vânzările pe produse și categorii pentru ultimele 30 de zile. Include:\n1. Top 20 produse după venit — grafic bar\n2. Distribuție venituri pe categorii — grafic doughnut\n3. Top 10 produse după unități vândute — tabel cu SKU, produs, categorie, unități, venit RON\n\nSortare: descrescător după venit.",
                'sort_order'  => 11,
            ],
            [
                'title'       => 'Vânzări: AOV – Valoare Medie Comandă',
                'content'     => "Analizează evoluția valorii medii a comenzii (AOV) în ultimele 90 de zile. Include:\n1. AOV zilnic — grafic line cu trend\n2. AOV pe categorie principală de produse — grafic bar\n3. Distribuția comenzilor pe intervale de valoare: sub 100 RON / 100–300 / 300–500 / 500–1000 / peste 1000 RON — grafic bar\n\nCompară AOV-ul curent față de luna anterioară (scalar %).",
                'sort_order'  => 12,
            ],
            [
                'title'       => 'Vânzări: Raport Vouchere și Discounturi',
                'content'     => "Analizează impactul voucherelor și discounturilor în ultimele 30 de zile. Include:\n1. Vouchere folosite: cod, utilizări, valoare totală redusă — tabel\n2. Comenzi cu discount vs. fără discount: număr, %, venit total — scalare comparative\n3. AOV mediu cu discount vs. fără discount — scalar\n4. Evoluție zilnică a valorii discounturilor acordate — grafic line\n\nSortare: după valoarea totală redusă, descrescător.",
                'sort_order'  => 13,
            ],
            [
                'title'       => 'Vânzări: Raport Retururi și Rambursuri',
                'content'     => "Analizează retururile din ultimele 30 de zile. Include:\n1. Evoluție zilnică a numărului de retururi — grafic line\n2. Rata de retur per categorie de produse (%) — grafic bar\n3. Top 10 produse returnate: produs, SKU, unități returnate, valoare RON — tabel\n4. Valoarea totală a rambursurilor acordate — scalar\n\nCompară rata de retur cu luna anterioară.",
                'sort_order'  => 14,
            ],
            [
                'title'       => 'Vânzări: Profitabilitate pe Categorii',
                'content'     => "Analizează performanța financiară pe categorii de produse. Include:\n1. Venit total net (după retururi) per categorie — grafic bar\n2. Valoarea stocului curent imobilizat per categorie — tabel\n3. Raport vânzări/stoc (rotație estimată) per categorie\n4. Categorii cu cel mai mare și cel mai mic venit net — scalare\n\nNotează dacă datele de cost de achiziție nu sunt disponibile.",
                'sort_order'  => 15,
            ],

            // ═══════════════════════════════════════════
            // 2. COMPORTAMENT UTILIZATORI
            // ═══════════════════════════════════════════

            [
                'title'       => 'Conversie: Rată de Conversie',
                'content'     => "Analizează rata de conversie din ultimele 30 de zile pe baza datelor interne. Include:\n1. Rată conversie globală: sesiuni → comenzi finalizate — scalar cu %\n2. Evoluție zilnică a ratei de conversie — grafic line\n3. Conversie pe tip dispozitiv (mobile/desktop/tablet) dacă datele sunt disponibile — grafic bar\n\nCompară rata de conversie față de luna anterioară.",
                'sort_order'  => 20,
            ],
            [
                'title'       => 'Conversie: Analiză Funnel de Conversie',
                'content'     => "Generează analiza completă a funnelului de conversie. Include vizualizarea pașilor:\nVizitare produs → Adăugare în coș → Inițiere checkout → Comandă finalizată\n\n1. Număr utilizatori/sesiuni per pas — grafic funnel\n2. Rată de drop-off între fiecare pas (%) — tabel\n3. Cel mai slab pas din funnel (unde se pierd cel mai mulți utilizatori) — scalar\n\nPerioadă: ultimele 30 de zile. Compară cu luna anterioară.",
                'sort_order'  => 21,
            ],
            [
                'title'       => 'Conversie: Coșuri Abandonate',
                'content'     => "Analizează coșurile abandonate din ultimele 30 de zile. Include:\n1. Coșuri abandonate vs. finalizate: număr și % — scalare\n2. Valoarea totală a coșurilor abandonate — scalar RON\n3. Top 15 produse lăsate în coș fără finalizare comandă: produs, de câte ori abandonat, valoare medie coș — tabel\n4. Evoluție zilnică a abandonurilor — grafic line\n\nSortare produse: după frecvența abandonului, descrescător.",
                'sort_order'  => 22,
            ],
            [
                'title'       => 'Conversie: Performanță Pagini și Sesiuni',
                'content'     => "Analizează performanța sesiunilor și paginilor din ultimele 30 de zile. Include:\n1. Top 20 pagini după numărul de sesiuni — tabel\n2. Top 10 pagini de ieșire (exit pages) — tabel\n3. Distribuție sesiuni pe tip dispozitiv: mobile / desktop / tablet — grafic doughnut\n4. Evoluție zilnică a sesiunilor totale — grafic line\n\nFolosește datele disponibile din kpi_daily_traffic sau kpi_events.",
                'sort_order'  => 23,
            ],
            [
                'title'       => 'Conversie: Căutări Interne pe Site',
                'content'     => "Analizează căutările interne ale utilizatorilor din ultimele 30 de zile (din kpi_events, eveniment search_performed). Include:\n1. Top 30 termeni căutați — tabel cu termen și număr căutări\n2. Căutări fără rezultate — dacă datele sunt disponibile\n3. Evoluție volum căutări zilnic — grafic line\n4. Total căutări unice — scalar\n\nDacă evenimentul search_performed nu este înregistrat, anunță și sugerează alternativă.",
                'sort_order'  => 24,
            ],

            // ═══════════════════════════════════════════
            // 3. CLIENȚI & LOIALITATE
            // ═══════════════════════════════════════════

            [
                'title'       => 'Clienți: Clienți Noi vs. Recurenți',
                'content'     => "Analizează distribuția clienților noi față de clienții recurenți în ultimele 30 de zile. Include:\n1. % clienți noi vs. recurenți — scalar\n2. Evoluție lunară pe ultimele 6 luni — grafic bar grupat (noi / recurenți)\n3. AOV mediu clienți noi vs. AOV clienți recurenți — scalare comparative\n4. Venit total generat de fiecare segment — scalare\n\nDefinim 'recurent' = a mai plasat cel puțin o comandă înainte de intervalul analizat.",
                'sort_order'  => 30,
            ],
            [
                'title'       => 'Clienți: Valoarea pe Viață a Clientului (CLV)',
                'content'     => "Calculează valoarea pe viață a clienților (CLV/LTV). Include:\n1. CLV mediu per client activ — scalar RON\n2. Distribuție CLV pe segmente: sub 200 / 200–500 / 500–1000 / 1000–3000 / peste 3000 RON — grafic bar\n3. Top 50 clienți după valoarea totală a comenzilor: client, număr comenzi, venit total, data primei comenzi — tabel\n\nPerioadă: toată istoria. Clienți cu cel puțin o comandă finalizată.",
                'sort_order'  => 31,
            ],
            [
                'title'       => 'Clienți: Analiză Cohortă Retenție',
                'content'     => "Generează analiza de cohortă a clienților pe ultimele 6 luni. Grupează clienții după luna primei comenzi și arată câți au revenit în lunile următoare.\n\nInclude:\n1. Tabel cohortă: rânduri = luna achiziției, coloane = luna 0/1/2/3/4/5, valori = % clienți care au plasat cel puțin o comandă\n2. Cohorta cu cea mai bună retenție — scalar\n3. Rata medie de retenție la 30/60/90 de zile — scalare\n\nAcest raport ajută la evaluarea loialității și a eficienței campaniilor de retenție.",
                'sort_order'  => 32,
            ],
            [
                'title'       => 'Clienți: Rata de Revenire la Cumpărare',
                'content'     => "Analizează comportamentul de revenire al clienților. Include:\n1. Distribuție clienți după numărul de comenzi: 1 / 2 / 3 / 4–6 / 7+ comenzi — grafic bar\n2. Timp mediu între comenzi pentru clienți recurenți — scalar (zile)\n3. Evoluție lunară a ratei de revenire pe ultimele 6 luni — grafic line\n4. Top 3 categorii preferate de clienții cu 3+ comenzi — tabel\n\nCompară rata de revenire față de luna anterioară (scalar %).",
                'sort_order'  => 33,
            ],
            [
                'title'       => 'Clienți: Segmentare RFM',
                'content'     => "Generează segmentarea RFM a bazei de clienți (Recency, Frequency, Monetary). Include:\n1. Distribuție clienți pe segmente RFM: Champions / Loyal / Potential Loyal / At Risk / Lost / New — tabel cu număr clienți și % per segment\n2. Venit total generat per segment — grafic bar\n3. Segmentul cu cel mai mare risc de pierdere (At Risk + Lost): număr și valoare istorică — scalare\n\nFolosește tabelul kpi_customer_rfm dacă disponibil. Altfel calculează din site_orders (ultimele 365 zile).",
                'sort_order'  => 34,
            ],
            [
                'title'       => 'Clienți: Clienți Inactivi – Risc Churn',
                'content'     => "Identifică clienții cu risc de churn: nu au mai plasat comenzi în ultimele 60, 90 și 180 de zile. Include:\n1. Număr clienți inactivi pe fiecare prag de timp — scalare\n2. Valoarea istorică totală a clienților inactivi (potențial de reactivare) — scalar RON\n3. Top 20 clienți inactivi după valoarea istorică: client, ultima comandă, număr comenzi, valoare totală — tabel\n\nSortare: valoare istorică descrescătoare. Aceștia sunt prioritari pentru campanii de reactivare.",
                'sort_order'  => 35,
            ],
            [
                'title'       => 'Clienți: Recenzii și Satisfacție Produse',
                'content'     => "Analizează recenziile produselor din magazin. Include:\n1. Distribuție scoruri recenzii (1–5 stele) — grafic bar\n2. Rating mediu per categorie de produse — tabel\n3. Top 10 produse cu cel mai bun rating (minim 5 recenzii) — tabel\n4. Bottom 10 produse cu cel mai slab rating (minim 3 recenzii) — tabel\n5. Evoluție rating mediu global pe ultimele 6 luni — grafic line\n\nSursa: site_products_reviews.",
                'sort_order'  => 36,
            ],

            // ═══════════════════════════════════════════
            // 4. PRODUSE & STOC
            // ═══════════════════════════════════════════

            [
                'title'       => 'Produse: Bestsellers și Worst Performers',
                'content'     => "Analizează performanța produselor în ultimele 30 de zile. Include:\n1. Top 20 produse după unități vândute — grafic bar (SKU, produs, categorie, unități)\n2. Top 20 produse după venit RON — grafic bar\n3. Bottom 20 produse: vând cel mai puțin dar au stoc disponibil — tabel (SKU, produs, categorie, unități vândute, stoc curent, venit)\n\nSortare bottom performers: venit crescător. Acestea sunt candidatele pentru lichidare sau promovare.",
                'sort_order'  => 40,
            ],
            [
                'title'       => 'Stocuri: Stoc Critic și Epuizat',
                'content'     => "Analizează starea critică a stocurilor. Include:\n1. Produse cu STOC EPUIZAT (stoc = 0) dar cu vânzări recente — tabel: SKU, produs, categorie, velocity/zi, valoare vânzări pierdute estimate\n2. Produse cu STOC CRITIC: mai puțin de 7 zile acoperire la velocity curentă — tabel cu urgență\n3. Produse cu SUPRASTOC: DOI > 90 zile — tabel: produs, stoc curent, DOI, valoare imobilizată RON\n4. Valoarea totală a vânzărilor potențial pierdute din cauza lipsei de stoc — scalar\n\nPrioritizare: STOC EPUIZAT primul, STOC CRITIC al doilea.",
                'sort_order'  => 41,
            ],
            [
                'title'       => 'Stocuri: Rotația Stocului și Lista de Reaprovizionare',
                'content'     => "Analizează rotația stocului și generează lista de reaprovizionare pentru acoperire 30 de zile + safety stock. Include:\n1. Velocity zilnică per SKU (unități vândute ultimele 90 zile / 90)\n2. DOI (Days of Inventory) per categorie — grafic bar\n3. Lista de reaprovizionare: SKU, produs, categorie, stoc curent, velocity/zi, DOI, cantitate necesară 30 zile — tabel\n\nSortare: DOI crescător (cele mai urgente primele). STOC CRITIC = DOI < 7 zile. STOC REDUS = DOI 7–30 zile.",
                'sort_order'  => 42,
            ],
            [
                'title'       => 'Stocuri: Stoc Fără Mișcare (Dead Stock)',
                'content'     => "Identifică produsele cu stoc imobilizat fără mișcare. Include:\n1. Produse cu 0 vânzări în ultimele 90 de zile dar cu stoc > 0: SKU, produs, categorie, stoc curent, preț, valoare imobilizată RON — tabel\n2. Valoarea totală a stocului fără mișcare — scalar RON\n3. Distribuție stoc fără mișcare pe categorii — grafic doughnut\n4. Top 10 produse cu cea mai mare valoare imobilizată — tabel\n\nSortare: valoare imobilizată descrescătoare. Candidați pentru discount agresiv sau lichidare.",
                'sort_order'  => 43,
            ],
            [
                'title'       => 'Produse: Produse Cumpărate Împreună (Cross-sell)',
                'content'     => "Analizează produsele frecvent cumpărate împreună pentru oportunități de cross-sell și upsell. Include:\n1. Top 20 perechi de produse comandate în aceeași comandă: produs A, produs B, de câte ori împreună, venit combinat mediu — tabel\n2. Categorii cu cel mai mare număr de produse co-cumpărate — grafic bar\n3. SKU-uri cu cel mai mare potențial de bundle — tabel\n\nPerioadă: ultimele 90 de zile. Minimum 3 co-apariții pentru a fi incluse.",
                'sort_order'  => 44,
            ],
            [
                'title'       => 'Produse: Wishlist și Produse Favorite',
                'content'     => "Analizează produsele salvate la dorințe/favorite de utilizatori (din kpi_events, eveniment add_to_wishlist). Include:\n1. Top 30 produse adăugate la wishlist: produs, categorie, de câte ori salvat — tabel\n2. Produse adăugate la wishlist dar necumpărate în ultimele 30 de zile — tabel\n3. Rata de conversie wishlist → comandă per produs (dacă datele permit)\n\nDacă evenimentul add_to_wishlist nu este disponibil în kpi_events, anunță și propune alternativă.",
                'sort_order'  => 45,
            ],

            // ═══════════════════════════════════════════
            // 5. OPERAȚIONAL & LOGISTICĂ
            // ═══════════════════════════════════════════

            [
                'title'       => 'Logistica: Distribuție Comenzi pe Status',
                'content'     => "Analizează distribuția comenzilor pe status în ultimele 30 de zile. Include:\n1. Număr comenzi per status (confirmat / în procesare / livrat / anulat / retur) — grafic bar\n2. Evoluție zilnică: comenzi finalizate vs. anulate — grafic line\n3. Rata de anulare: număr și % din total — scalar, comparație față de luna anterioară\n4. Comenzi în așteptare (neconfirmate sau nelivrate) — scalar\n\nSursa: site_orders. Statusuri din site_orders_status_trans.",
                'sort_order'  => 50,
            ],
            [
                'title'       => 'Logistica: Performanță Procesare și Livrare',
                'content'     => "Analizează eficiența procesului de procesare a comenzilor în ultimele 30 de zile. Include:\n1. Timp mediu de la plasarea comenzii la confirmare — scalar (ore)\n2. Timp mediu de la confirmare la livrare — scalar (zile)\n3. Distribuție comenzi pe metodă de livrare — grafic doughnut\n4. AOV per metodă de livrare — grafic bar\n\nDacă datele de tracking livrare nu sunt complete, specifică ce date sunt disponibile și calculează ce e posibil.",
                'sort_order'  => 51,
            ],
            [
                'title'       => 'Logistica: Metode de Plată',
                'content'     => "Analizează metodele de plată folosite în ultimele 30 de zile. Include:\n1. Distribuție comenzi finalizate per metodă de plată — grafic doughnut\n2. AOV mediu per metodă de plată — grafic bar\n3. Evoluție lunară a fiecărei metode de plată pe ultimele 6 luni — grafic line\n4. Metoda de plată cu cea mai mare valoare totală generată — scalar\n\nSursa: site_orders (join pe site_payment_methods_trans pentru nume metodă).",
                'sort_order'  => 52,
            ],

            // ═══════════════════════════════════════════
            // 6. FINANCIAR & STRATEGIC
            // ═══════════════════════════════════════════

            [
                'title'       => 'Financiar: Dashboard Executiv Lunar',
                'content'     => "Generează dashboard-ul executiv pentru luna curentă cu toți indicatorii cheie. Include câte un scalar per metrică, fiecare cu valoarea curentă și % variație față de luna precedentă:\n- Venituri totale RON\n- Număr total comenzi\n- AOV mediu\n- Clienți noi\n- Rată de retur (%)\n- Top categorie după venit\n- Top produs după unități vândute\n\nFormat: 7 scalare, concise, cu indicator vizual de creștere/scădere.",
                'sort_order'  => 60,
            ],
            [
                'title'       => 'Financiar: Profitabilitate Netă după Retururi',
                'content'     => "Analizează profitabilitatea netă pe categorii de produse ținând cont de retururi. Include:\n1. Venit brut per categorie — grafic bar\n2. Valoarea retururilor per categorie — grafic bar\n3. Venit net după retururi per categorie — tabel comparativ\n4. Rata de retur per categorie (%) — grafic bar\n5. Top 3 categorii cu cel mai bun venit net și top 3 cu cel mai mare impact al retururilor — scalare\n\nPerioadă: ultimele 30 de zile.",
                'sort_order'  => 61,
            ],
            [
                'title'       => 'Financiar: Evoluție Strategică 6 Luni',
                'content'     => "Generează raportul de evoluție strategică pe ultimele 6 luni. Include evoluția lunară pentru fiecare indicator:\n1. Venituri totale lunare — grafic line\n2. AOV mediu lunar — grafic line\n3. Clienți noi per lună — grafic bar\n4. Rată de retur lunară (%) — grafic line\n5. Număr comenzi per lună — grafic bar\n\nPrezintă toate 5 grafice și un tabel comparativ lunar cu toate metricile. Identifică tendința principală (creștere / stagnare / declin) pentru fiecare indicator.",
                'sort_order'  => 62,
            ],

        ];

        foreach ($prompts as $data) {
            Prompt::updateOrCreate(
                ['title' => $data['title']],
                [
                    'content'    => $data['content'],
                    'sort_order' => $data['sort_order'],
                    // categoria = prefixul titlului („Vânzări: …”), ca în galeria grupată
                    'category'   => str_contains($data['title'], ':') ? trim(strstr($data['title'], ':', true)) : null,
                ]
            );
        }
    }
}
