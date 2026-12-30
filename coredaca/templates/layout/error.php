<?php $requestLog = \App\Log\StudentRequestLog::forRequest($this->getRequest()); ?>
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>MedUC</title>
    <style>
        body { margin: 0; padding: 3rem 1rem; color: #191b22; background: #f5f5f7; font: 1rem/1.55 system-ui, sans-serif; }
        main { box-sizing: border-box; max-width: 40rem; margin: auto; padding: 2rem; border-radius: 1rem; background: #fff; }
        a { color: #b7183a; font-weight: 650; }
        .support { color: #525665; }
    </style>
</head>
<body>
    <main>
        <a href="/">Về trang chủ MedUC</a>
        <?= $this->fetch('content') ?>
        <?php if ($requestLog): ?>
            <p class="support">Mã hỗ trợ <code><?= h($requestLog->id()) ?></code></p>
        <?php endif; ?>
    </main>
</body>
</html>
