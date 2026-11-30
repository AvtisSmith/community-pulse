<?php use AstraCommunity\Http; ?>

<section class="card narrow stack">
    <h1><?= Http::e($heading) ?></h1>
    <p><?= Http::e($description) ?></p>
    <form method="post" action="<?= Http::e($action) ?>">
        <input type="hidden" name="_csrf" value="<?= Http::e(Http::csrf()) ?>">
        <input type="hidden" name="token" value="<?= Http::e($token) ?>">
        <button type="submit"><?= Http::e($button) ?></button>
    </form>
</section>
