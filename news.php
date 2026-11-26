<?php
require_once 'config/db.php';

$newsList =$pdo->query("SELECT id, title, content, created_at FROM news ORDER BY created_at DESC")->fetchAll();

$pageTitle = 'Новости клуба — CyberArena';
require_once 'includes/header.php';
?>

<section class="py-5">
    <div class="container" style="max-width: 960px;">
        <h1 class="section-title mb-4">НОВОСТИ КЛУБА</h1>

        <?php if (empty($newsList)): ?>
            <div class="cyber-card p-5 text-center text-secondary">
                Новостей пока нет. Добавьте первую новость через панель администратора.
            </div>
        <?php else: ?>
            <div class="d-flex flex-column gap-4">
                <?php foreach ($newsList as$item): ?>
                    <article class="cyber-card p-4 p-md-5">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                            <h2 class="h4 fw-bold mb-0"><?= htmlspecialchars($item['title']) ?></h2>
                            <span class="small text-secondary">
                                <?= date('d.m.Y H:i', strtotime($item['created_at'])) ?>
                            </span>
                        </div>
                        <p class="text-secondary mb-0" style="white-space: pre-line;">
                            <?= htmlspecialchars($item['content']) ?>
                        </p>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require_once 'includes/footer.php'; ?>