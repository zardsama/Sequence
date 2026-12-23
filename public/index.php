<?php

$env = is_file(__DIR__ . '/../.env')
    ? parse_ini_file(__DIR__ . '/../.env', false, INI_SCANNER_RAW)
    : [];
$projectName = trim((string) ($env['PROJECT_NAME'] ?? 'Sequence'));
$projectName = $projectName !== '' ? $projectName : 'Sequence';

// git 태그 기준 버전 (태그-커밋 해시, 태그가 최신 커밋이면 태그, 태그가 없으면 커밋 해시, git 을 쓸 수 없으면 VERSION 파일)
exec('git -C ' . escapeshellarg(__DIR__) . ' describe --tags --always 2>&1', $output, $code);
$version = $code === 0
    ? preg_replace('/-\d+-g([0-9a-f]+)$/', '-$1', $output[0])
    : trim((string) @file_get_contents(__DIR__ . '/../VERSION'));

?><!DOCTYPE html>
<html lang="ko">
<head>
    <title><?= htmlspecialchars($projectName, ENT_QUOTES, 'UTF-8') ?></title>
    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0, maximum-scale=3.0, minimum-scale=1.0, user-scalable=yes, viewport-fit=cover"
    >
    <link id="favicon" rel="shortcut icon" href="images/favicon.svg">
    <link rel="icon" href="images/favicon.svg" sizes="128x128">

    <!-- vue 3.5.21 -->
    <script src="js/vue/vue3.js"></script>

    <!-- vue router 4.5.1 -->
    <script src="js/vue/vue-router.js"></script>

    <!-- vue3-sfc-loader 0.9.5 -->
    <script src="js/vue/vue3-sfc-loader.js"></script>

    <!-- Vue Datepicker v10.0.0 -->
    <script src="js/vue/vue-datepicker.js"></script>
    <link rel="stylesheet" href="styles/vue-datepicker.css">

    <!-- xeicon -->
    <link rel="stylesheet" href="styles/xeicon.min.css">

    <!-- application -->
    <script src="js/common.js"></script>
    <script type="module" src="js/router.js"></script>
    <link rel="stylesheet" type="text/css" href="styles/style.css">
</head>
<body
    data-theme="<?= htmlspecialchars($_COOKIE['theme'] ?? 'pink', ENT_QUOTES, 'UTF-8') ?>"
    data-version="<?= htmlspecialchars($version, ENT_QUOTES, 'UTF-8') ?>">

<div id="app">
    <layout></layout>

    <toast ref="toast"></toast>
    <modal ref="modal"></modal>
    <tooltip ref="tooltip"></tooltip>
</div>

<script type="module" src="js/index.js"></script>
</body>
</html>
