{{-- Fonts and styles shared by one report card and the page of every report card. --}}
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&family=Instrument+Serif:ital@0;1&display=swap">
<style>
:root{--desk:#e7ede8;--paper:#fff;--ink:#15231b;--muted:#5d6e64;--line:#dbe4dd;--soft:#f3f7f4;--green:#075332;--green-2:#1d6b45;
  --ok:#1f7a4c;--ok-bg:#dff1e6;--ok2-bg:#e8f4ec;--late:#9a6510;--late-bg:#fbefd7;--exc:#3c5a8a;--exc-bg:#e2eaf7;--abs:#9b3527;--abs-bg:#f8e0dc;--none:#eef2ef;
  --display:"Instrument Serif",Georgia,"Times New Roman",serif;--body:"Manrope",system-ui,-apple-system,"Segoe UI",sans-serif;color-scheme:light}
*{box-sizing:border-box}
body{margin:0;background:var(--desk);color:var(--ink);font:14px/1.5 var(--body);padding:24px 16px}
.toolbar{max-width:820px;margin:0 auto 14px;display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;font-size:13px;color:var(--muted)}
.toolbar button{font:700 14px var(--body);padding:10px 18px;border:0;border-radius:8px;background:var(--green);color:#fff;cursor:pointer}
.toolbar button:focus-visible{outline:3px solid var(--green-2);outline-offset:2px}
.sheet{max-width:820px;margin:0 auto;background:var(--paper);border-radius:4px;box-shadow:0 1px 2px #0b2a1a14,0 18px 50px #0b2a1a1f;overflow:hidden}
.band{background:linear-gradient(120deg,var(--green),var(--green-2));color:#fff;padding:20px 32px;display:flex;gap:18px;align-items:center;-webkit-print-color-adjust:exact;print-color-adjust:exact}
.band img{width:54px;height:auto;background:#fff;border-radius:10px;padding:6px;flex:none}
.band h1{margin:0;font:400 31px/1.05 var(--display)}
.band p{margin:5px 0 0;font-size:13px;opacity:.85}
.who{display:grid;grid-template-columns:auto 1fr;gap:20px;align-items:center;padding:20px 32px;border-bottom:1px solid var(--line)}
.photo{width:76px;height:92px;border-radius:6px;background:var(--soft);border:1px dashed var(--line);display:grid;place-items:center;color:var(--muted);font-size:10px;text-align:center;overflow:hidden}
.photo img{width:100%;height:100%;object-fit:cover}
.name{font:400 28px/1.1 var(--display);margin:0}
.facts{display:flex;flex-wrap:wrap;gap:4px 18px;margin-top:6px;font-size:12.5px;color:var(--muted)}
.facts b{color:var(--ink)}
.result{display:grid;grid-template-columns:repeat(2,1fr);border-bottom:1px solid var(--line)}
.result>div{padding:16px 22px;border-left:1px solid var(--line)}
.result>div:first-child{border-left:0;padding-left:32px}
.label{font-size:10.5px;font-weight:800;letter-spacing:1.1px;text-transform:uppercase;color:var(--muted)}
.mid{font:400 38px/1 var(--display);color:var(--green);margin-top:6px;font-variant-numeric:tabular-nums}
.sub{font-size:11.5px;color:var(--muted);margin-top:4px}
.meter{height:5px;border-radius:999px;background:var(--none);margin-top:10px;overflow:hidden;-webkit-print-color-adjust:exact;print-color-adjust:exact}
.meter i{display:block;height:100%;background:var(--green-2)}
.body{padding:22px 32px 6px;display:grid;gap:24px}
h2{margin:0 0 10px;font-size:12px;font-weight:800;letter-spacing:1.2px;text-transform:uppercase;color:var(--green);display:flex;justify-content:space-between;align-items:baseline;gap:10px}
h2 span{font-weight:600;letter-spacing:0;text-transform:none;color:var(--muted);font-size:12px}
.weeks{display:grid;gap:6px}
.two{display:grid;grid-template-columns:1fr 1fr;gap:24px}
.two>section{min-width:0}
.week{display:grid;grid-template-columns:52px repeat(5,1fr);gap:5px;align-items:center}
.week>b{font-size:11px;color:var(--muted)}
.cell{border-radius:6px;padding:5px 3px 4px;text-align:center;font-variant-numeric:tabular-nums;min-width:0;-webkit-print-color-adjust:exact;print-color-adjust:exact}
.cell small{display:block;font-size:9.5px;color:var(--muted);font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.cell strong{display:block;font-size:12px;line-height:18px;min-height:18px}
.s5{background:var(--ok-bg);color:var(--ok)}.s4{background:var(--ok2-bg);color:var(--ok)}.s3{background:var(--late-bg);color:var(--late)}.s2{background:var(--abs-bg);color:var(--abs)}.s-{background:var(--none);color:var(--muted)}
.present{background:var(--ok-bg);color:var(--ok)}.late{background:var(--late-bg);color:var(--late)}.excused{background:var(--exc-bg);color:var(--exc)}.absent{background:var(--abs-bg);color:var(--abs)}.upcoming,.none{background:var(--none);color:var(--muted)}
.legend{display:flex;flex-wrap:wrap;gap:4px 12px;margin-top:9px;font-size:11px;color:var(--muted)}
.legend i{display:inline-block;width:10px;height:10px;border-radius:3px;margin-right:4px;vertical-align:-1px;-webkit-print-color-adjust:exact;print-color-adjust:exact}
.tally{display:flex;flex-wrap:wrap;gap:4px 14px;margin-top:6px;font-size:12.5px}
.tally b{font-variant-numeric:tabular-nums}
.tw{overflow-x:auto}
table{width:100%;border-collapse:collapse;font-size:12.5px}
th{text-align:left;font-size:10.5px;letter-spacing:.8px;text-transform:uppercase;color:var(--muted);font-weight:800;padding:0 8px 6px 0;border-bottom:1px solid var(--line)}
td{padding:8px 8px 8px 0;border-bottom:1px solid var(--line);vertical-align:top}
td.n,th.n{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}
td small{display:block;font-size:11px;color:var(--muted)}
.empty{color:var(--muted);font-size:12.5px;margin:0}
.lines{display:grid;gap:24px;padding:12px 0 4px}
.lines i{display:block;border-bottom:1px solid var(--line)}
.foot{display:flex;justify-content:space-between;gap:16px;flex-wrap:wrap;padding:18px 32px 20px;font-size:11.5px;color:var(--muted);border-top:1px solid var(--line);margin-top:16px}
@media (max-width:720px){.band,.who,.body,.foot{padding-left:18px;padding-right:18px}
  .result{grid-template-columns:1fr}.result>div,.result>div:first-child{border-left:0;border-top:1px solid var(--line);padding-left:18px}.two{grid-template-columns:1fr}.week{grid-template-columns:40px repeat(5,1fr)!important;gap:3px}}
@page{size:A4;margin:10mm}
@media print{body{background:#fff;padding:0}.toolbar{display:none}.sheet{box-shadow:none;max-width:none;border-radius:0}section,tr{break-inside:avoid}}
</style>
