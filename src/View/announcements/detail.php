<?php

use AstraCommunity\Announcements;
use AstraCommunity\Http;

?>

<div class="stack">
    <article class="card stack">
        <div class="meta">
            <a class="badge" href="/announcements?category=<?= Http::e(rawurlencode($announcement['category_slug'])) ?>"><?= Http::e($announcement['category_name']) ?></a>
            <time datetime="<?= Http::e(Announcements::isoTimestamp($announcement['published_at'])) ?>"><?= Http::e(substr($announcement['published_at'], 0, 16)) ?> UTC</time>
        </div>
        <h1><?= Http::e($announcement['title']) ?></h1>
        <div class="announcement-body"><?= nl2br(Http::e($announcement['body']), false) ?></div>
    </article>

    <div class="actions">
        <a class="button secondary" href="/announcements">К ленте</a>
    </div>
</div>
