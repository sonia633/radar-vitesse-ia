<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Connexion — Traffic Intersection Intelligence</title>
    <style>
        :root { --bg:#0f1117; --card:#1a1d27; --line:#272b38; --txt:#e6e8ee; --mut:#8b92a7; --red:#ff4d5e; --accent:#4d8bff; }
        * { box-sizing: border-box; }
        body { margin:0; min-height:100vh; display:flex; align-items:center; justify-content:center;
               font-family: system-ui, "Segoe UI", sans-serif; background:var(--bg); color:var(--txt); }
        .box { background:var(--card); border:1px solid var(--line); border-radius:16px;
               padding:34px 30px; width:340px; box-shadow:0 20px 60px rgba(0,0,0,.4); }
        .logo { text-align:center; font-size:30px; margin-bottom:6px; }
        h1 { font-size:17px; text-align:center; margin:0 0 24px; font-weight:600; }
        label { display:block; font-size:12px; color:var(--mut); margin:14px 0 6px; text-transform:uppercase; letter-spacing:.5px; }
        input { width:100%; padding:11px 13px; border-radius:9px; border:1px solid var(--line);
                background:#0f1117; color:var(--txt); font-size:14px; outline:none; }
        input:focus { border-color:var(--accent); }
        button { width:100%; margin-top:22px; padding:12px; border:none; border-radius:9px;
                 background:var(--accent); color:#fff; font-size:14px; font-weight:600; cursor:pointer; }
        button:hover { background:#3a78f0; }
        .err { background:rgba(255,77,94,.12); border:1px solid var(--red); color:var(--red);
               padding:10px 12px; border-radius:9px; font-size:13px; margin-bottom:8px; text-align:center; }
        .hint { margin-top:18px; text-align:center; font-size:12px; color:var(--mut); }
    </style>
</head>
<body>
    <form class="box" method="POST" action="/login">
        <div class="logo">🚦</div>
        <h1>Traffic Intersection Intelligence</h1>

        <?php if (!empty($error)): ?>
            <div class="err"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <label for="username">Identifiant</label>
        <input id="username" name="username" type="text" autofocus required>

        <label for="password">Mot de passe</label>
        <input id="password" name="password" type="password" required>

        <button type="submit">Se connecter</button>

        <div class="hint">Par défaut : <strong>admin</strong> / <strong>admin123</strong></div>
    </form>
</body>
</html>
