@push('head')
<style>
    .ad-hero { background: linear-gradient(120deg, #151a2d 0%, #243b8f 55%, #5b3cc4 100%); color: #fff; border-radius: 14px; padding: 22px 24px; margin-bottom: 18px; position: relative; overflow: hidden; }
    .ad-hero::after { content: ""; position: absolute; right: -60px; top: -60px; width: 240px; height: 240px; border-radius: 50%; background: radial-gradient(circle, rgba(255,255,255,.16), transparent 70%); }
    .ad-hero h1 { color: #fff; margin: 0 0 4px; }
    .ad-hero .sub { color: #c9d2f3; font-size: 13px; }
    .ad-hero .head { display: flex; justify-content: space-between; gap: 16px; flex-wrap: wrap; align-items: flex-start; position: relative; z-index: 1; }
    .ad-periods { display: inline-flex; background: rgba(255,255,255,.12); border-radius: 999px; padding: 3px; gap: 2px; }
    .ad-periods a { color: #dfe5ff; padding: 5px 12px; border-radius: 999px; font-size: 13px; font-weight: 600; }
    .ad-periods a:hover { text-decoration: none; background: rgba(255,255,255,.12); }
    .ad-periods a.on { background: #fff; color: #1f2a5c; }
    .ad-kpis { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: 10px; margin-top: 18px; position: relative; z-index: 1; }
    .ad-kpi { background: rgba(255,255,255,.1); border: 1px solid rgba(255,255,255,.14); border-radius: 10px; padding: 10px 12px; }
    .ad-kpi .k { font-size: 11px; color: #c9d2f3; text-transform: uppercase; letter-spacing: .05em; }
    .ad-kpi .v { font-size: 22px; font-weight: 700; line-height: 1.25; }
    .ad-kpi .h { font-size: 12px; color: #c9d2f3; }
    .ad-live-dot { display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: #34d399; margin-right: 6px; box-shadow: 0 0 0 0 rgba(52,211,153,.7); animation: adPulse 1.8s infinite; vertical-align: middle; }
    @keyframes adPulse { 0% { box-shadow: 0 0 0 0 rgba(52,211,153,.6); } 70% { box-shadow: 0 0 0 8px rgba(52,211,153,0); } 100% { box-shadow: 0 0 0 0 rgba(52,211,153,0); } }

    .ad-section { display: flex; justify-content: space-between; align-items: baseline; margin: 6px 0 10px; gap: 10px; flex-wrap: wrap; }
    .ad-section h2 { margin: 0; }
    .ad-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(290px, 1fr)); gap: 14px; margin-bottom: 22px; }
    .ad-card { background: #fff; border: 1px solid var(--border); border-radius: 12px; padding: 14px; display: flex; flex-direction: column; gap: 10px; transition: box-shadow .15s, transform .15s; position: relative; }
    .ad-card:hover { box-shadow: 0 8px 24px rgba(16,24,40,.08); transform: translateY(-1px); }
    .ad-card.is-busy { border-color: #a7f3d0; box-shadow: 0 0 0 3px #ecfdf5; }
    .ad-card.is-offline { opacity: .62; }
    .ad-card .top { display: flex; gap: 10px; align-items: center; }
    .ad-card .who { min-width: 0; flex: 1; }
    .ad-card .name { font-weight: 700; font-size: 15px; color: var(--text); display: block; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .ad-card .role { font-size: 12px; color: var(--muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .ad-avatar { width: 42px; height: 42px; border-radius: 12px; display: grid; place-items: center; font-size: 21px; flex-shrink: 0; color: #fff; position: relative; }
    .ad-avatar.lg { width: 64px; height: 64px; font-size: 32px; border-radius: 16px; }
    .ad-avatar .st { position: absolute; right: -3px; bottom: -3px; width: 13px; height: 13px; border-radius: 50%; border: 2px solid #fff; }
    .ad-activity { font-size: 13px; background: #f8f9fc; border-radius: 8px; padding: 7px 9px; min-height: 34px; color: #344054; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
    .ad-activity.empty { color: var(--muted); font-style: italic; }
    .ad-metrics { display: grid; grid-template-columns: repeat(4, 1fr); gap: 6px; text-align: center; }
    .ad-metrics .m b { display: block; font-size: 15px; }
    .ad-metrics .m span { font-size: 11px; color: var(--muted); }
    .ad-foot { display: flex; justify-content: space-between; align-items: center; gap: 8px; font-size: 12px; color: var(--muted); }
    .ad-bar { height: 6px; border-radius: 999px; background: #eef0f4; overflow: hidden; }
    .ad-bar > span { display: block; height: 100%; border-radius: 999px; background: linear-gradient(90deg, #22c55e, #16a34a); }
    .ad-bar.warn > span { background: linear-gradient(90deg, #f59e0b, #d97706); }
    .ad-bar.bad > span { background: linear-gradient(90deg, #ef4444, #b91c1c); }

    .ad-pill { display: inline-flex; align-items: center; gap: 6px; padding: 3px 9px; border-radius: 999px; font-size: 12px; font-weight: 600; white-space: nowrap; }
    .ad-pill::before { content: ""; width: 7px; height: 7px; border-radius: 50%; background: currentColor; }
    .s-working, .s-thinking { background: #dcfce7; color: #15803d; }
    .s-working::before, .s-thinking::before { animation: adPulse 1.8s infinite; }
    .s-reviewing { background: #fef3c7; color: #a16207; }
    .s-blocked { background: #fee2e2; color: #b91c1c; }
    .s-idle { background: #eef2ff; color: #4338ca; }
    .s-offline { background: #f1f5f9; color: #64748b; }
    .st.s-working, .st.s-thinking { background: #22c55e; } .st.s-reviewing { background: #f59e0b; } .st.s-blocked { background: #ef4444; } .st.s-idle { background: #818cf8; } .st.s-offline { background: #94a3b8; }

    .ad-spark { width: 100%; height: 34px; display: block; }
    .ad-rank td { vertical-align: middle; }
    .ad-rank .pos { font-weight: 800; color: #98a2b3; width: 34px; }
    .ad-rank tr:nth-child(1) .pos { color: #d4a017; } .ad-rank tr:nth-child(2) .pos { color: #8b95a7; } .ad-rank tr:nth-child(3) .pos { color: #b87333; }
    .ad-rank .agent a { white-space: nowrap; }
    .ad-feed.cols { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); column-gap: 28px; }
    .ad-feed.cols li:nth-last-child(2):nth-child(odd) { border-bottom: 0; }
    @media (max-width: 900px) { .ad-feed.cols { grid-template-columns: 1fr; } }
    .ad-rank .agent { display: flex; gap: 8px; align-items: center; }
    .ad-rank .agent .ad-avatar { width: 30px; height: 30px; font-size: 15px; border-radius: 8px; }
    .ad-two { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 1fr); gap: 16px; }
    .ad-feed { list-style: none; margin: 0; padding: 0; }
    .ad-feed li { display: flex; gap: 10px; padding: 9px 0; border-bottom: 1px solid var(--border); align-items: flex-start; }
    .ad-feed li:last-child { border-bottom: 0; }
    .ad-feed .ic { width: 26px; height: 26px; border-radius: 8px; display: grid; place-items: center; font-size: 13px; flex-shrink: 0; }
    .ad-feed .ok { background: #dcfce7; } .ad-feed .err { background: #fee2e2; } .ad-feed .run { background: #e0e7ff; }
    .ad-feed .t { font-size: 13px; line-height: 1.4; min-width: 0; }
    .ad-chart { display: flex; align-items: flex-end; gap: 3px; height: 150px; padding-top: 10px; }
    .ad-chart .col { flex: 1; display: flex; flex-direction: column; justify-content: flex-end; align-items: center; height: 100%; min-width: 0; }
    .ad-chart .b { width: 100%; max-width: 26px; background: linear-gradient(180deg, #6d8bff, #2f5bea); border-radius: 4px 4px 0 0; min-height: 2px; }
    .ad-chart .b.zero { background: #e5e7eb; }
    .ad-chart .l { font-size: 10px; color: var(--muted); margin-top: 4px; white-space: nowrap; }
    @media (max-width: 1100px) { .ad-kpis { grid-template-columns: repeat(3, minmax(0, 1fr)); } .ad-two { grid-template-columns: 1fr; } }
    @media (max-width: 640px) { .ad-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
</style>
@endpush
