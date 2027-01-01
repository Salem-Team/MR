/** How a printed contract looks, in the company's colours. From resources/views/work/contracts. */
export const paperStyle = (brand: string, dark: string, accent: string, [back, ink]: [back: string, ink: string]) => `* { margin: 0; padding: 0; box-sizing: border-box; }
html, body { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
body { font-family: 'CairoPdf', 'CairoPdfLatin', 'Segoe UI', Tahoma, sans-serif; direction: rtl; text-align: right; color: #1a2433; font-size: 13px; line-height: 1.95; background: #fff; }
.doc-shell { width: 100%; border-collapse: collapse; }
.doc-shell > thead > tr > td, .doc-shell > tbody > tr > td { padding: 0; }
.run-head { border-bottom: 2px solid ${brand}; padding-bottom: 8px !important; margin-bottom: 0; }
.run-head-grid { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
.run-head-brand { display: flex; align-items: center; gap: 10px; }
.run-head-logo { max-height: 34px; max-width: 110px; }
.run-head-name { font-size: 13px; font-weight: 700; color: ${dark}; line-height: 1.4; white-space: nowrap; }
.run-head-ref { font-size: 10.5px; color: #64748b; text-align: left; line-height: 1.6; }
.run-head-ref strong { color: ${brand}; font-weight: 700; }
.doc-body { padding-top: 22px !important; }
.hero { text-align: center; margin-bottom: 26px; }
.hero-eyebrow { display: inline-block; padding: 4px 18px; border: 1px solid ${brand}; border-radius: 999px; color: ${brand}; font-size: 10.5px; font-weight: 700; letter-spacing: 0.04em; line-height: 1.8; }
.hero-title { font-size: 25px; font-weight: 700; color: ${dark}; line-height: 1.55; margin: 12px auto 10px; max-width: 88%; }
.hero-rule { width: 120px; height: 3px; margin: 0 auto 14px; background: ${brand}; border-radius: 3px; }
.hero-meta { display: flex; flex-wrap: wrap; justify-content: center; gap: 8px; }
.chip { display: inline-block; padding: 3px 14px; border-radius: 999px; background: #f1f5f9; color: #334155; font-size: 10.5px; font-weight: 700; line-height: 1.9; }
.chip-label { color: #64748b; font-weight: 400; }
.chip-status { background: ${back}; color: ${ink}; }
.section { margin-bottom: 20px; }
.section-head { display: flex; align-items: center; gap: 10px; margin-bottom: 10px; }
.section-index { width: 22px; height: 22px; flex: 0 0 22px; border-radius: 6px; background: ${brand}; color: #fff; font-size: 11px; font-weight: 700; text-align: center; line-height: 22px; }
.section-title { font-size: 14.5px; font-weight: 700; color: ${dark}; line-height: 1.5; }
.section-line { flex: 1 1 auto; height: 1px; background: #e2e8f0; }
.parties { display: flex; gap: 12px; break-inside: avoid; }
.party { flex: 1 1 50%; border: 1px solid #e2e8f0; border-top: 3px solid ${brand}; border-radius: 10px; padding: 12px 14px; background: #fbfdff; }
.party-role { font-size: 10px; font-weight: 700; color: ${brand}; letter-spacing: 0.03em; line-height: 1.8; }
.party-name { font-size: 14px; font-weight: 700; color: #0f172a; line-height: 1.6; margin-bottom: 4px; }
.party-line { font-size: 11px; color: #475569; line-height: 1.85; }
.party-line .k { color: #94a3b8; }
.party-line .v { unicode-bidi: isolate; }
.facts { display: flex; flex-wrap: wrap; gap: 10px; break-inside: avoid; }
.fact { flex: 1 1 calc(33.333% - 7px); min-width: 150px; border: 1px solid #e8edf4; border-radius: 10px; padding: 9px 12px; background: #f9fbfd; }
.fact-label { font-size: 9.5px; color: #7c8ba1; line-height: 1.7; }
.fact-value { font-size: 12.5px; font-weight: 700; color: #16233a; line-height: 1.6; }
.fact-value .num { direction: ltr; unicode-bidi: embed; display: inline-block; }
.value-strip { margin-top: 10px; border-radius: 10px; padding: 12px 16px; background: ${dark}; color: #fff; display: flex; align-items: center; justify-content: space-between; gap: 14px; break-inside: avoid; }
.value-strip .vs-label { font-size: 10.5px; opacity: 0.82; line-height: 1.7; }
.value-strip .vs-amount { font-size: 19px; font-weight: 700; line-height: 1.5; }
.value-strip .vs-words { font-size: 11px; opacity: 0.9; line-height: 1.8; max-width: 62%; text-align: left; }
.info-card { border: 1px solid #e2e8f0; border-right: 4px solid ${accent}; border-radius: 8px; padding: 11px 14px; background: #fbfdff; break-inside: avoid; }
.info-card .ic-title { font-size: 12.5px; font-weight: 700; color: #16233a; line-height: 1.7; }
.info-card .ic-sub { font-size: 10.5px; color: #64748b; line-height: 1.8; }
.info-card .ic-link { font-size: 10px; color: ${brand}; direction: ltr; unicode-bidi: embed; word-break: break-all; }
.legal { border: 1px solid #e8edf4; border-radius: 10px; padding: 14px 16px; background: #fff; }
.legal-terms { background: #fffdf7; border-color: #f0e4c8; }
.legal-heading { font-size: 13px; font-weight: 700; color: ${dark}; line-height: 1.8; margin: 12px 0 4px; padding-right: 12px; border-right: 3px solid ${brand}; break-after: avoid; }
.legal-heading:first-child { margin-top: 0; }
.legal-p { font-size: 12.5px; color: #24314a; line-height: 1.95; margin-bottom: 6px; text-align: justify; }
.legal-item { position: relative; padding-right: 20px; font-size: 12.5px; color: #24314a; line-height: 1.95; margin-bottom: 4px; }
.legal-item::before { content: ''; position: absolute; top: 9px; right: 4px; width: 5px; height: 5px; border-radius: 2px; background: ${brand}; }
.legal-num { position: relative; padding-right: 26px; font-size: 12.5px; color: #24314a; line-height: 1.95; margin-bottom: 4px; }
.legal-num .marker { position: absolute; right: 0; top: 0; min-width: 20px; font-size: 11px; font-weight: 700; color: ${brand}; direction: ltr; unicode-bidi: embed; }
.legal-divider { height: 1px; background: #e2e8f0; margin: 12px 0; }
.legal-empty { font-size: 12px; color: #94a3b8; }
.attach-list { display: flex; flex-wrap: wrap; gap: 8px; }
.attach-item { border: 1px solid #e2e8f0; border-radius: 8px; padding: 6px 12px; background: #f8fafc; font-size: 11px; color: #334155; line-height: 1.8; }
.section-sign { break-inside: avoid; }
.signatures { display: flex; gap: 14px; margin-top: 6px; break-inside: avoid; }
.sign-box { flex: 1 1 50%; border: 1px solid #d8e0ea; border-radius: 10px; padding: 12px 14px 14px; background: #fff; }
.sign-role { font-size: 11px; font-weight: 700; color: ${dark}; line-height: 1.8; margin-bottom: 8px; }
.sign-field { font-size: 10.5px; color: #64748b; line-height: 2.4; }
.sign-field .dots { display: inline-block; border-bottom: 1px dotted #94a3b8; min-width: 62%; margin-right: 4px; }
.sign-space { height: 90px; border-bottom: 1px solid #334155; margin: 6px 0 6px; }
.sign-caption { font-size: 10px; color: #7c8ba1; line-height: 1.8; }
.stamp-hint { margin-top: 8px; border: 1px dashed #cbd5e1; border-radius: 8px; text-align: center; font-size: 9.5px; color: #a3aec0; padding: 8px 4px; line-height: 1.6; }
.doc-foot { margin-top: 20px; border-top: 1px solid #e2e8f0; padding-top: 10px; display: flex; justify-content: space-between; gap: 12px; font-size: 9.5px; color: #94a3b8; line-height: 1.8; }
.doc-foot .num { direction: ltr; unicode-bidi: embed; }
.watermark { position: fixed; top: 44%; left: 0; right: 0; text-align: center; font-size: 62px; font-weight: 700; color: rgba(30, 41, 59, 0.045); transform: rotate(-32deg); z-index: -1; }`;

/** The text of a cost plus or bill of quantities contract. */
export const DOCUMENT_STYLE = `html { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
body { margin: 0; font-family: 'CairoPdfLatin', 'CairoPdf', 'Amiri', sans-serif; font-size: 11pt; line-height: 1.85; color: #1f2023; background: #fff; }
@media screen { body { padding: 16px; } }
table.page { width: 100%; border-collapse: collapse; }
table.page td { padding: 0; }
thead { display: table-header-group; }
tfoot { display: table-footer-group; }
.hero { background: #202328; border-radius: 10px; overflow: hidden; text-align: center; padding-bottom: 12px; margin-bottom: 12px; }
.hero img.cover { display: block; width: 100%; }
.hero img.logo { max-height: 60px; margin-top: 14px; padding: 6px; border-radius: 6px; background: #fff; }
.basmala { color: #e8e2d8; font-weight: 700; padding-top: 8px; }
h1 { color: #fff; font-size: 18pt; line-height: 1.6; margin: 0; }
.bar { width: 90px; height: 3px; background: #c9a061; margin: 4px auto 0; }
.card { border: 1px solid #e8e2d8; border-radius: 8px; background: #fbfaf8; margin-bottom: 10px; -webkit-box-decoration-break: clone; box-decoration-break: clone; }
h2 { font-size: 12.5pt; margin: 0; padding: 4px 12px; background: #f6f0e5; border-right: 5px solid #c9a061; border-bottom: 1px solid #e8e2d8; break-after: avoid; }
.body { padding: 7px 14px; }
p { margin: 0 0 4px; text-align: justify; white-space: pre-wrap; orphans: 3; widows: 3; }
p b { color: #6e5120; }
p.item { padding-inline-start: 26px; text-indent: -26px; margin-bottom: 3px; }
.n { display: inline-block; width: 20px; margin-inline-end: 6px; text-indent: 0; text-align: center; border-radius: 4px; background: #f6f0e5; color: #6e5120; font-weight: 700; font-size: 9.5pt; }
h3 { font-size: 11.5pt; color: #6e5120; margin: 6px 0 3px; border-bottom: 1px solid #c9a061; break-after: avoid; }
table.row { width: 100%; table-layout: fixed; border-collapse: collapse; break-inside: avoid; }
table.row td { border: 1px solid #e8e2d8; padding: 1px 8px; vertical-align: top; }
table.row td.k { width: 110px; background: #f6f0e5; font-weight: 700; }
.end { background: #f3ecdf; border-radius: 8px; overflow: hidden; break-inside: avoid; }
.end td { padding: 14px 10px; vertical-align: middle; text-align: center; font-weight: 700; font-size: 14pt; }
.end img { display: block; width: 100%; }
.sign { width: 100%; font-weight: 700; border-collapse: collapse; }
table.sign { break-inside: avoid; }
table.sign td { width: 50%; text-align: center; padding: 24px 0 24px; vertical-align: top; }
.sign span { display: inline-block; min-width: 55%; border-bottom: 2px solid #c9a061; padding-bottom: 110px; }`;
/** On top of it while it is being written. */
export const EDITOR_STYLE = `[contenteditable] { white-space: pre-wrap; outline: none; cursor: text; border-radius: 3px; }
[contenteditable]:hover { background: rgba(201, 160, 97, .14); }
[contenteditable]:focus { background: rgba(201, 160, 97, .22); box-shadow: 0 0 0 1px #c9a061; }
[data-t]:empty, [data-h]:empty { display: inline-block; min-width: 8em; }
[data-h]:empty::before { content: 'عنوان (اختياري)'; opacity: .45; }
.f { font-weight: 700; color: #6e5120; border-bottom: 1px dashed #c9a061; }
.end .f { font-size: inherit; }
.f:empty { display: inline-block; min-width: 7em; vertical-align: bottom; }
.f:empty::before { content: '....................'; font-weight: 400; }
input.f { font: inherit; font-weight: 700; border-width: 0 0 1px; background: transparent; padding: 0; max-width: 100%; }
.hero [contenteditable] { display: inline-block; min-width: 8em; }
.tools { display: flex; flex-wrap: wrap; gap: 6px; justify-content: flex-end; padding: 0 10px 8px; }
.tools button, .add { font: inherit; font-size: 9.5pt; min-height: 32px; padding: 0 12px; border: 1px solid #c9a061; border-radius: 6px; background: #fff; color: #6e5120; cursor: pointer; }
.tools button:disabled { opacity: .4; cursor: default; }
.add { display: block; width: 100%; margin-bottom: 10px; border-style: dashed; }
@media (max-width: 600px) { body { padding: 8px; font-size: 10pt; } .body { padding: 7px 8px; } table.page { table-layout: fixed; width: 100%; } table.row, table.row tbody, table.row tr, table.row td { display: block; box-sizing: border-box; } table.row td.k { width: auto; } }`;
/** The mail that carries a contract. */
export const MAIL_STYLE = `body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; direction: rtl; text-align: right; background-color: #f8f9fa; padding: 20px; line-height: 1.6; }
.container { max-width: 600px; margin: 0 auto; background: white; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 6px rgba(0,0,0,0.1); }
.header { background: linear-gradient(135deg, #6366f1 0%, #4338ca 100%); color: white; padding: 30px; text-align: center; }
.header h1 { margin: 0; font-size: 24px; font-weight: 600; }
.header p { margin: 10px 0 0; opacity: 0.9; }
.content { padding: 30px; }
.contract-info { background: #f8f9fa; border-radius: 8px; padding: 20px; margin-bottom: 20px; }
.contract-info h3 { margin: 0 0 15px; color: #374151; font-size: 16px; }
.info-row { display: flex; justify-content: space-between; padding: 8px 0; border-bottom: 1px solid #e5e7eb; }
.info-row:last-child { border-bottom: none; }
.label { color: #6b7280; font-size: 14px; }
.value { font-weight: 600; color: #111827; }
.message-box { background: #eff6ff; border-right: 4px solid #6366f1; padding: 15px; border-radius: 8px; margin-bottom: 20px; }
.message-box p { margin: 0; color: #374151; }
.footer { background: #f9fafb; padding: 20px 30px; text-align: center; font-size: 12px; color: #6b7280; }
.attachment-note { background: #ecfdf5; border: 1px dashed #10b981; border-radius: 8px; padding: 15px; text-align: center; color: #065f46; }
.attachment-note strong { display: block; margin-bottom: 5px; }`;
