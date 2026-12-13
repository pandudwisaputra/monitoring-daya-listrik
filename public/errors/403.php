<?php
// public/errors/403.php
http_response_code(403);
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <title>403 – Akses Ditolak</title>
  <style>
    body { font-family: 'Inter', system-ui, sans-serif; display: flex; align-items: center; justify-content: center;
           min-height: 100vh; background: #1f242d; color: #ffffff; text-align: center; }
    h1 { font-size: 3rem; margin-bottom: 0.5rem; color: #ef4444; }
  </style>
</head>
<body>
  <div>
    <h1>403</h1>
    <p>Akses ditolak. Anda tidak memiliki izin untuk halaman ini.</p>
    <a href="../dashboard.php" style="color:#00adb5;text-decoration:none;font-weight:600">Kembali ke Dashboard</a>
  </div>
</body>
</html>
