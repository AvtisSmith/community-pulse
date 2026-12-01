<!doctype html>
<html lang="ru">
<meta charset="utf-8">
<title><?= $escape($title) ?></title>
<p><?= $escape($category) ?></p>
<h1><?= $escape($title) ?></h1>
<p><?= nl2br($escape($body), false) ?></p>
<p><a href="<?= $escape($url) ?>">Отписаться от этой категории</a></p>
</html>
