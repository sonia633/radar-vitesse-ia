<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Traffic Intersection Intelligence — Dashboard</title>
    <style>
        :root { --bg:#0f1117; --card:#1a1d27; --line:#272b38; --txt:#e6e8ee; --mut:#8b92a7; --red:#ff4d5e; }
        * { box-sizing: border-box; }
        body { margin:0; font-family: system-ui, "Segoe UI", sans-serif; background:var(--bg); color:var(--txt); }
        header { padding:18px 26px; border-bottom:1px solid var(--line); display:flex; align-items:center; justify-content:space-between; }
        header h1 { font-size:18px; margin:0; letter-spacing:.3px; }
        .live { font-size:12px; color:var(--mut); display:flex; align-items:center; gap:8px; }
        .dot { width:9px; height:9px; border-radius:50%; background:var(--red); animation:pulse 1.4s infinite; }
        @keyframes pulse { 0%,100%{opacity:1} 50%{opacity:.3} }
        .stats { display:flex; gap:14px; padding:18px 26px; flex-wrap:wrap; }
        .stat { background:var(--card); border:1px solid var(--line); border-radius:12px; padding:14px 18px; min-width:150px; }
        .stat .n { font-size:26px; font-weight:700; }
        .stat .l { font-size:12px; color:var(--mut); text-transform:uppercase; letter-spacing:.5px; }
        .grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(280px,1fr)); gap:16px; padding:8px 26px 40px; }
        .card { background:var(--card); border:1px solid var(--line); border-radius:14px; overflow:hidden; }
        .card img { width:100%; height:160px; object-fit:cover; background:#000; display:block; }
        .card .body { padding:12px 14px; }
        .badge { display:inline-block; background:var(--red); color:#fff; font-weight:700; font-size:13px; padding:3px 10px; border-radius:999px; }
        .row { display:flex; justify-content:space-between; margin-top:8px; font-size:13px; }
        .row .k { color:var(--mut); }
        .empty { padding:60px; text-align:center; color:var(--mut); }
        .user { display:flex; align-items:center; gap:14px; font-size:13px; color:var(--mut); }
        .user a { color:var(--red); text-decoration:none; border:1px solid var(--line);
                  padding:6px 12px; border-radius:8px; }
        .user a:hover { border-color:var(--red); }
    </style>
</head>
<body>
    <header>
        <h1>🚦 Traffic Intersection Intelligence System</h1>
        <div class="user">
            <span class="live"><span class="dot"></span> Temps réel · seuil 50 km/h</span>
            <span>👤 <?= htmlspecialchars(current_user()['username'] ?? '') ?></span>
            <a href="/logout">Déconnexion</a>
        </div>
    </header>

    <div class="stats">
        <div class="stat"><div class="n" id="stat-total">0</div><div class="l">Infractions</div></div>
        <div class="stat"><div class="n" id="stat-max">0</div><div class="l">Vitesse max (km/h)</div></div>
        <div class="stat"><div class="n" id="stat-last">—</div><div class="l">Dernière capture</div></div>
    </div>

    <div class="grid" id="grid"></div>

    <script>
        const ENDPOINT = "/api/infractions";

        function card(i) {
            const img = i.image_url
                ? `<img src="${i.image_url}" alt="capture ${i.id_vehicule}">`
                : `<div style="height:160px;background:#000;display:flex;align-items:center;justify-content:center;color:#444">aucune image</div>`;
            return `<div class="card">
                ${img}
                <div class="body">
                    <span class="badge">${Math.round(i.vitesse)} km/h</span>
                    <div class="row"><span class="k">Véhicule</span><span>#${i.id_vehicule}</span></div>
                    <div class="row"><span class="k">Zone</span><span>${i.zone}</span></div>
                    <div class="row"><span class="k">Détecté</span><span>${i.created_at}</span></div>
                </div>
            </div>`;
        }

        async function refresh() {
            try {
                const res = await fetch(ENDPOINT, { headers: { 'Accept': 'application/json' } });
                const data = await res.json();
                const grid = document.getElementById('grid');
                grid.innerHTML = data.length
                    ? data.map(card).join('')
                    : `<div class="empty">En attente d'infractions…</div>`;
                document.getElementById('stat-total').textContent = data.length;
                document.getElementById('stat-max').textContent =
                    data.length ? Math.round(Math.max(...data.map(d => d.vitesse))) : 0;
                document.getElementById('stat-last').textContent =
                    data.length ? data[0].created_at.split(' ')[1] : '—';
            } catch (e) {
                console.error('Polling error', e);
            }
        }

        refresh();
        setInterval(refresh, 3000);
    </script>
</body>
</html>
