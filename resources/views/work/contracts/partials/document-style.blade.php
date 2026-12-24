        html { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        body { margin: 0; font-family: 'CairoPdfLatin', 'CairoPdf', 'Amiri', sans-serif; font-size: 11pt; line-height: 1.85; color: #1f2023; background: #fff; }
        @media screen { body { padding: 16px; } }
        table.page { width: 100%; border-collapse: collapse; }
        table.page td { padding: 0; }
        thead { display: table-header-group; }
        tfoot { display: table-footer-group; }
        /* رأس بشكل بطاقة المعاينة */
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
        /* المسافة على الخلية: padding الجدول لا يعمل مع border-collapse. الأسفل مساحة الإمضاء */
        table.sign { break-inside: avoid; }
        table.sign td { width: 50%; text-align: center; padding: 24px 0 24px; vertical-align: top; }
        .sign span { display: inline-block; min-width: 55%; border-bottom: 2px solid #c9a061; padding-bottom: 110px; }
