<style>
  /* Local Offline PDF Report Stylesheet — zero external CDN dependency */
  @page { margin: 0; }
  * { box-sizing: border-box; }
  body {
    font-family: 'Tajawal', 'DejaVu Sans', Tahoma, Arial, sans-serif;
    direction: rtl;
    color: #0f172a;
    background: #ffffff;
    font-size: 12px;
    line-height: 1.55;
    margin: 0;
    padding: 0;
    -webkit-print-color-adjust: exact !important;
    print-color-adjust: exact !important;
  }
  .relative { position: relative; }
  .absolute { position: absolute; }
  .inset-x-0 { left: 0; right: 0; }
  .top-0 { top: 0; }
  .right-0 { right: 0; }
  .-top-6 { top: -18px; }
  .-top-2 { top: -6px; }
  .left-1\/2 { left: 50%; }
  .right-1\/2 { right: 50%; }
  .-translate-x-1\/2 { transform: translateX(-50%); }
  .translate-x-1\/2 { transform: translateX(50%); }
  .z-10 { z-index: 10; }
  .pointer-events-none { pointer-events: none; }
  .overflow-hidden { overflow: hidden; }
  .flex { display: flex; }
  .flex-col { flex-direction: column; }
  .flex-wrap { flex-wrap: wrap; }
  .items-start { align-items: flex-start; }
  .items-center { align-items: center; }
  .items-end { align-items: flex-end; }
  .justify-start { justify-content: flex-start; }
  .justify-center { justify-content: center; }
  .justify-between { justify-content: space-between; }
  .grid { display: grid; }
  .grid-cols-2 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .grid-cols-3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
  .grid-cols-4 { grid-template-columns: repeat(4, minmax(0, 1fr)); }
  .gap-0\.5 { gap: 2px; }
  .gap-1\.5 { gap: 6px; }
  .gap-2 { gap: 8px; }
  .gap-3 { gap: 12px; }
  .gap-4 { gap: 16px; }
  .gap-6 { gap: 20px; }
  .w-full { width: 100%; }
  .w-1 { width: 4px; }
  .w-1\.5 { width: 6px; }
  .w-2 { width: 8px; }
  .w-14 { width: 56px; }
  .w-20 { width: 76px; }
  .w-24 { width: 96px; }
  .w-28 { width: 112px; }
  .w-\[24\%\] { width: 24%; }
  .w-\[38\%\] { width: 38%; }
  .max-w-\[240px\] { max-width: 240px; }
  .h-px { height: 1px; }
  .h-1 { height: 4px; }
  .h-1\.5 { height: 6px; }
  .h-2 { height: 8px; }
  .h-10 { height: 38px; }
  .h-14 { height: 56px; }
  .h-20 { height: 76px; }
  .h-24 { height: 96px; }
  .h-28 { height: 104px; }
  .min-h-\[95px\] { min-height: 90px; }
  .p-1 { padding: 4px; }
  .p-2\.5 { padding: 10px; }
  .p-3 { padding: 12px; }
  .p-4 { padding: 14px; }
  .px-2 { padding-left: 8px; padding-right: 8px; }
  .px-3 { padding-left: 12px; padding-right: 12px; }
  .px-4 { padding-left: 16px; padding-right: 16px; }
  .py-0\.5 { padding-top: 2px; padding-bottom: 2px; }
  .py-1 { padding-top: 4px; padding-bottom: 4px; }
  .py-2 { padding-top: 8px; padding-bottom: 8px; }
  .pt-0\.5 { padding-top: 2px; }
  .pt-3 { padding-top: 12px; }
  .pt-4 { padding-top: 16px; }
  .pb-1 { padding-bottom: 4px; }
  .pb-4 { padding-bottom: 14px; }
  .pr-3 { padding-right: 12px; }
  .pr-3\.5 { padding-right: 14px; }
  .mt-0\.5 { margin-top: 2px; }
  .mt-1 { margin-top: 4px; }
  .mt-2\.5 { margin-top: 10px; }
  .mt-4 { margin-top: 16px; }
  .mt-8 { margin-top: 24px; }
  .mb-1 { margin-bottom: 4px; }
  .mb-4 { margin-bottom: 14px; }
  .mb-6 { margin-bottom: 20px; }
  .mb-8 { margin-bottom: 24px; }
  .my-0\.5 { margin-top: 2px; margin-bottom: 2px; }
  .border { border: 1px solid #e2e8f0; }
  .border-b { border-bottom: 1px solid #e2e8f0; }
  .border-b-2 { border-bottom: 2px solid #cbd5e1; }
  .border-t { border-top: 1px solid #e2e8f0; }
  .border-r-\[3px\] { border-right-width: 3px; border-right-style: solid; }
  .border-dashed { border-style: dashed; }
  .border-slate-200 { border-color: #e2e8f0; }
  .border-slate-300 { border-color: #cbd5e1; }
  .rounded { border-radius: 4px; }
  .rounded-md { border-radius: 6px; }
  .rounded-lg { border-radius: 8px; }
  .rounded-xl { border-radius: 8px; }
  .rounded-full { border-radius: 9999px; }
  .rounded-b-md { border-bottom-left-radius: 6px; border-bottom-right-radius: 6px; }
  .bg-white { background-color: #ffffff; }
  .bg-slate-50, .bg-slate-50\/50 { background-color: #f8fafc; }
  .bg-slate-100 { background-color: #f1f5f9; }
  .bg-slate-200 { background-color: #e2e8f0; }
  .bg-slate-300 { background-color: #cbd5e1; }
  .text-slate-400 { color: #94a3b8; }
  .text-slate-500 { color: #64748b; }
  .text-slate-600 { color: #475569; }
  .text-slate-700 { color: #334155; }
  .text-slate-800 { color: #1e293b; }
  .text-slate-900 { color: #0f172a; }
  .text-center { text-align: center; }
  .text-right { text-align: right; }
  .text-left { text-align: left; }
  .text-\[10px\] { font-size: 10px; }
  .text-\[11px\] { font-size: 11px; }
  .text-xs { font-size: 11.5px; }
  .text-sm { font-size: 13px; }
  .text-lg { font-size: 16px; }
  .text-xl { font-size: 18px; }
  .font-semibold { font-weight: 600; }
  .font-bold { font-weight: 700; }
  .font-black { font-weight: 800; }
  .font-mono { font-family: Consolas, monospace; }
  .italic { font-style: italic; }
  .uppercase { text-transform: uppercase; }
  .whitespace-nowrap { white-space: nowrap; }
  .leading-none { line-height: 1.1; }
  .leading-tight { line-height: 1.25; }
  .opacity-5 { opacity: 0.05; }
  .opacity-80 { opacity: 0.8; }
  .object-contain { object-fit: contain; }
  .page-break-inside-avoid { page-break-inside: avoid; break-inside: avoid; }

  /* Unified Report Table */
  table.pdf-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 11px;
    margin-top: 10px;
  }
  table.pdf-table thead th {
    background: #f8fafc;
    color: #334155;
    font-weight: 700;
    text-align: right;
    padding: 7px 8px;
    border: 1px solid #cbd5e1;
  }
  table.pdf-table tbody td {
    padding: 6px 8px;
    border: 1px solid #e2e8f0;
    color: #1e293b;
  }
  table.pdf-table tbody tr:nth-child(even) { background: #f8fafc; }
  table.pdf-table tr { page-break-inside: avoid; break-inside: avoid; }
</style>
