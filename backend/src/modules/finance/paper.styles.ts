/** How the papers of the accounts look, in the company's colours. From resources/views/exports. */

/** An invoice. */
export const invoiceStyle = (brand: string, dark: string, accent: string) => `* { box-sizing: border-box; }
th, td { unicode-bidi: isolate; }
body { font-family: 'Segoe UI', Tahoma, Arial, sans-serif; margin: 0; padding: 24px 16px 48px; color: #1a1a1a; line-height: 1.55; direction: rtl; font-size: 14px; background: #f3f5f9; }
.sheet { max-width: 960px; margin: 0 auto; background: #fff; padding: 28px 32px; border-radius: 16px; box-shadow: 0 8px 32px rgba(17,24,39,0.08); }
.glass-card { background: #fff; border: 1px solid #e8ecf2; border-radius: 14px; box-shadow: 0 2px 8px rgba(17,24,39,0.04); }
.doc-header { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: 20px; margin-bottom: 24px; padding: 16px 18px; border-bottom: 3px solid ${brand}; }
.brand-block { text-align: right; flex: 1 1 200px; }
.brand-logo { max-height: 56px; max-width: 180px; margin-bottom: 8px; }
.office-name { font-size: 16px; font-weight: 700; color: ${brand}; }
.doc-title-block { text-align: left; flex: 1 1 200px; }
.doc-title { font-size: 24px; font-weight: 800; margin: 0 0 6px; color: #222; }
.doc-sub { font-size: 13px; color: #666; }
.kpi-grid { display: grid; grid-template-columns: 1fr; gap: 12px; margin-bottom: 16px; }
.kpi { color: #fff; padding: 14px 16px; border-radius: 12px; }
.kpi .kpi-label { font-size: 12px; opacity: .85; margin-bottom: 4px; }
.kpi .kpi-value { font-size: 18px; font-weight: 800; line-height: 1.25; }
.kpi-primary { background: linear-gradient(135deg, ${brand} 0%, ${dark} 100%); }
.kpi-info { background: linear-gradient(135deg, ${accent} 0%, ${brand} 100%); }
.kpi-success { background: linear-gradient(135deg, #10b981 0%, #047857 100%); }
.kpi-error { background: linear-gradient(135deg, #f43f5e 0%, #e11d48 100%); }
.meta-grid { display: grid; grid-template-columns: 1fr; gap: 12px; margin-bottom: 20px; }
.meta-card { padding: 14px 16px; background: #fff; border: 1px solid #e8ecf2; border-radius: 12px; }
.section-label { font-weight: 700; color: ${brand}; font-size: 12px; margin-bottom: 10px; padding-bottom: 6px; border-bottom: 1px solid #e8ecf2; }
.meta-line { margin-bottom: 6px; }
.status-pill { display: inline-block; margin-top: 8px; padding: 6px 16px; border-radius: 999px; font-size: 12px; font-weight: 700; background: #eef2ff; color: #3730a3; }
.table-scroll { width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; margin-bottom: 20px; border-radius: 8px; border: 1px solid #e8ecf2; }
.items-table { width: 100%; min-width: 480px; border-collapse: collapse; font-size: 13px; direction: rtl; }
.items-table th { background: ${brand}; color: #fff; padding: 12px 10px; text-align: right; white-space: nowrap; }
.items-table td { padding: 10px; border-bottom: 1px solid #e8ecf2; text-align: right; vertical-align: top; }
.items-table tr:nth-child(even) td { background: #fafcff; }
.totals-table { width: 100%; max-width: 380px; margin-right: 0; margin-left: auto; border-collapse: collapse; font-size: 14px; border: 1px solid #e3e8f5; border-radius: 12px; overflow: hidden; background: #fff; }
.totals-table td { padding: 10px 12px; text-align: right; }
.totals-label { color: #555; font-weight: 700; }
.totals-grand { background: #eef2ff; font-size: 16px; font-weight: 800; color: ${brand}; border-top: 2px solid ${brand}; }
.notes-block { margin-top: 16px; padding: 14px 16px; background: #fff; border: 1px solid #e8ecf2; border-radius: 12px; }
.footer { margin-top: 28px; text-align: center; font-size: 12px; color: #888; border-top: 1px solid #e0dcd0; padding-top: 16px; }
@media print { body { background: #fff; padding: 0; } .sheet { box-shadow: none; border-radius: 0; max-width: none; padding: 16px; } .table-scroll { border: none; overflow: visible; } .items-table { min-width: 0; font-size: 11px; } .items-table th, .items-table td { padding: 6px 4px; } }
@media (min-width: 640px) { .kpi-grid { grid-template-columns: repeat(2, 1fr); } .meta-grid { grid-template-columns: 1fr 1fr; } }`;
/** A credit note. */
export const creditNoteStyle = (brand: string, dark: string, accent: string) => `* { box-sizing: border-box; }
body { font-family: 'Segoe UI', Tahoma, Arial, sans-serif; margin: 0; padding: 24px 16px 48px; background: #f3f5f9; color: #1a1a1a; direction: rtl; }
.sheet { max-width: 920px; margin: 0 auto; background: #fff; padding: 28px 32px; border-radius: 16px; box-shadow: 0 8px 32px rgba(17,24,39,0.08); }
.header { display: flex; justify-content: space-between; align-items: flex-start; gap: 20px; border-bottom: 3px solid ${brand}; padding: 16px 18px; border-radius: 14px; border: 1px solid #e8ecf2; margin-bottom: 16px; }
.logo { max-height: 56px; max-width: 180px; margin-bottom: 8px; }
.office { font-size: 16px; font-weight: 700; color: ${brand}; }
.title { text-align: left; }
.title h1 { margin: 0 0 6px; font-size: 24px; }
.sub { color: #666; font-size: 13px; }
.kpis { display: grid; grid-template-columns: 1fr; gap: 12px; margin-bottom: 16px; }
.kpi { color: #fff; border-radius: 12px; padding: 14px 16px; }
.kpi-label { font-size: 12px; opacity: .85; margin-bottom: 4px; }
.kpi-value { font-size: 18px; font-weight: 800; }
.k1 { background: linear-gradient(135deg, ${brand} 0%, ${dark} 100%); }
.k2 { background: linear-gradient(135deg, #10b981 0%, #047857 100%); }
.k3 { background: linear-gradient(135deg, ${accent} 0%, ${brand} 100%); }
.k4 { background: linear-gradient(135deg, #f43f5e 0%, #e11d48 100%); }
.grid { display: grid; grid-template-columns: 1fr; gap: 12px; margin-bottom: 16px; }
.card { border: 1px solid #e8ecf2; border-radius: 12px; padding: 14px 16px; background: #fff; }
.label { font-size: 12px; font-weight: 700; color: ${brand}; border-bottom: 1px solid #e8ecf2; padding-bottom: 6px; margin-bottom: 10px; }
.line { margin-bottom: 6px; }
.footer { margin-top: 26px; border-top: 1px solid #e0dcd0; padding-top: 14px; text-align: center; color: #888; font-size: 12px; }
@media (min-width: 640px) { .kpis { grid-template-columns: repeat(2,1fr); } .grid { grid-template-columns: 1fr 1fr; } }
@media print { body { background: #fff; padding: 0; } .sheet { box-shadow: none; border-radius: 0; max-width: none; padding: 16px; } }`;
/** A tax invoice, in black whatever the company. */
export const TAX_INVOICE_STYLE = `@page { size: A4; margin: 10mm 8mm 12mm; @bottom-center { content: counter(page) "/" counter(pages); font: 10pt Arial, sans-serif; } }
* { box-sizing: border-box; }
body { margin: 0; padding: 7mm 9mm 0; direction: rtl; color: #000; font-family: Tahoma, CairoPdfLatin, CairoPdf, Amiri, 'DejaVu Sans', sans-serif; font-size: 9.5pt; line-height: 1.3; }
@media screen { body { width: 210mm; margin: 0 auto; padding: 17mm; } }
table { width: 100%; border-collapse: collapse; }
td, th { vertical-align: top; text-align: right; padding: 0; }
.ltr { direction: ltr; unicode-bidi: embed; }
.logo { max-width: 32mm; max-height: 34mm; }
.seller-name { font-size: 12.5pt; font-weight: bold; }
.doc-title { white-space: nowrap; text-align: left; font-size: 17pt; font-weight: bold; line-height: 1.25; }
.qr { width: 23mm; height: 23mm; margin-top: 2mm; }
.rule { border-top: 3pt solid #000; margin: 12mm 0 7mm; }
.nowrap { white-space: nowrap; }
.items { margin-top: 13mm; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
.items th { background: #e5e5e5; border: solid #000; border-width: 1.5px 0; padding: 7px 3px; text-align: center; vertical-align: middle; }
.items { border: 1px solid #000; }
.items td { border: 1px solid #000; padding: 6px 4px; text-align: center; }
.items tr, .totals tr { page-break-inside: avoid; }
.totals { width: 40%; margin-right: 60%; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
.totals td { border-bottom: 1.5px solid #000; padding: 5px 6px; }
.totals .label { font-weight: bold; width: 62%; }
.totals .value { white-space: nowrap; }
.totals .strong td { background: #e5e5e5; font-weight: bold; }
.riyal { height: 8pt; vertical-align: -1px; }
.notes { margin-top: 10mm; }`;
/** A receipt or payment voucher. */
export const VOUCHER_STYLE = `* { box-sizing: border-box; }
@page { size: A4; margin: 8mm; }
body { font-family: 'Segoe UI', Tahoma, Arial, sans-serif; margin: 0; padding: 16px; background: #f3f5f9; color: #1a1a1a; font-size: 13px; }
.copy { max-width: 760px; margin: 0 auto 16px; background: #fff; border: 1px solid #333; border-radius: 8px; padding: 14px 18px; break-inside: avoid; }
.head { display: flex; justify-content: space-between; align-items: center; gap: 12px; border-bottom: 2px solid #333; padding-bottom: 8px; }
.logo { max-height: 44px; max-width: 150px; }
h1 { margin: 0; font-size: 19px; text-align: center; }
table { width: 100%; border-collapse: collapse; margin-top: 8px; }
td { border-bottom: 1px dotted #999; padding: 5px 4px; vertical-align: top; }
td:first-child { width: 130px; font-weight: 700; }
.signs { display: flex; justify-content: space-between; gap: 16px; margin-top: 34px; text-align: center; }
.signs div { flex: 1; border-top: 1px solid #333; padding-top: 4px; }
.void { color: #c00; font-weight: 800; text-align: center; margin-top: 6px; }
.cut { max-width: 760px; margin: 0 auto 16px; border-top: 1px dashed #777; }
@media print { body { background: #fff; padding: 0; } .copy, .cut { max-width: none; } }`;
/** A price quote. */
export const QUOTE_STYLE = `* { box-sizing: border-box; }
html { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
body { margin: 0; font-family: 'CairoPdf', 'CairoPdfLatin', 'Segoe UI', Tahoma, sans-serif; color: #111; direction: rtl; font-size: 13px; line-height: 1.75; }
@media screen { body { background: #e9edf3; padding: 16px 0; } .page { width: 210mm; min-height: 297mm; margin: 0 auto; padding: 10mm 14mm; background: #fff; box-shadow: 0 8px 32px rgba(17,24,39,.12); position: relative; overflow: hidden; } .wm { position: absolute !important; } }
.wm { position: fixed; top: 50%; left: 50%; width: 120mm; transform: translate(-50%, -50%); opacity: .07; z-index: -1; }
.page { isolation: isolate; }
table.doc { width: 100%; border-collapse: collapse; }
table.doc > thead > tr > td, table.doc > tbody > tr > td, table.doc > tfoot > tr > td { padding: 0; }
.head { width: 100%; border-collapse: collapse; direction: ltr; margin-bottom: 5mm; font-size: 10px; line-height: 1.4; }
.head td { border: 1px solid #333; padding: 1mm 2mm; text-align: center; vertical-align: middle; }
.head img { max-height: 15mm; max-width: 100%; }
.head .t { font-size: 15px; font-weight: 700; direction: rtl; }
.foot { border-top: 1.5px solid #333; margin-top: 4mm; font-size: 10px; text-align: center; padding-top: 1mm; }
h1 { text-align: center; font-size: 19px; margin: 0; }
h2 { font-size: 14.5px; margin: 4mm 0 1mm; text-decoration: underline; break-after: avoid; }
.c { text-align: center; }
.date { font-weight: 700; text-decoration: underline; margin-top: 4mm; }
p { margin: 1.5mm 0; }
ul, ol { margin: 0; padding: 0 7mm 0 0; }
li { margin-bottom: .5mm; break-inside: avoid; }
.sign { display: flex; justify-content: space-between; margin: 10mm 10mm 0; padding-bottom: 20mm; font-weight: 700; break-inside: avoid; }`;
/** A 3D offer, on top of the text of a contract. */
export const OFFER_STYLE = `@media screen { body { max-width: 210mm; margin: 0 auto; } }
ul, ol { list-style: none; margin: 0; padding: 0; }
li { margin-bottom: 3px; break-inside: avoid; }
ul li::before { content: '✓ '; color: #b58a45; font-weight: 700; }
ul ul { padding-inline-start: 22px; }
ol { counter-reset: n; }
ol li { counter-increment: n; padding-inline-start: 26px; text-indent: -26px; }
ol li::before { content: counter(n); display: inline-block; width: 20px; margin-inline-end: 6px; text-indent: 0; text-align: center; border-radius: 4px; background: #f6f0e5; color: #6e5120; font-weight: 700; font-size: 9.5pt; }
.c { text-align: center; }
p.c { text-align: center; }
body { font-size: 10pt; line-height: 1.65; }
li { margin-bottom: 0; }
.card { margin-bottom: 7px; }
.body { padding: 5px 14px; }
.end td + td { width: 30%; }`;
/** On top of it while it is being written. */
export const OFFER_EDITOR_STYLE = `[data-f] { outline: 1px dashed #c9a061; outline-offset: 1px; border-radius: 3px; cursor: text; min-height: 1.65em; white-space: pre-wrap; }
span[data-f] { display: inline-block; min-width: 5em; vertical-align: top; }
[data-f]:focus { outline: 2px solid #6e5120; background: #fff; }
[data-f]:empty::before { content: attr(data-ph); color: #8a8780; font-weight: 400; }
ul[data-f] { padding-inline: 4px; }
h1 ~ .basmala { margin: 0 14px; }
.basmala[data-f]:focus { color: #202328; }
input, select, button { font: inherit; color: inherit; border: 1px solid #c9a061; border-radius: 4px; background: #fff; padding: 2px 6px; max-width: 100%; }
button { cursor: pointer; }
.edit-only { color: #6b6862; font-size: 8.5pt; font-weight: 400; }
.items { overflow-x: auto; margin-bottom: 6px; }
.items table { width: 100%; border-collapse: collapse; }
.items th, .items td { border: 1px solid #e8e2d8; padding: 3px; text-align: center; }
.items th { background: #f6f0e5; }
.items input { width: 100%; min-width: 4.5em; box-sizing: border-box; }
.items td.wide input { min-width: 12em; }
@media screen and (max-width: 600px) { body { padding: 6px; } table.page { table-layout: fixed; width: 100%; } table.row, table.row tbody, table.row tr, table.row td { display: block; box-sizing: border-box; } table.row td.k { width: auto; } }`;
