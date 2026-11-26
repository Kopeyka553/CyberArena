<?php
// api/filter_schedule.php

function renderScheduleHtml(string $discipline = '', string $day = '', string $format = ''): string
{
    $xmlPath = __DIR__ . '/../data/schedule.xml';
    $xslPath = __DIR__ . '/../data/schedule.xsl';

    if (!file_exists($xmlPath) || !file_exists($xslPath)) {
        return '<div class="booking-item-card text-center py-4 text-secondary">Файлы расписания не найдены.</div>';
    }

    // Основной способ: нативный XSLTProcessor
    if (class_exists('XSLTProcessor')) {
        $xml = new DOMDocument();
        $xml->load($xmlPath);

        $xsl = new DOMDocument();
        $xsl->load($xslPath);

        $proc = new XSLTProcessor();
        $proc->importStylesheet($xsl);
        $proc->setParameter('', 'discipline', $discipline);
        $proc->setParameter('', 'day', $day);
        $proc->setParameter('', 'format', $format);

        return $proc->transformToXML($xml) ?: '';
    }

    // Запасной вариант на случай, если в php.ini не включено extension=xsl
    $xml = simplexml_load_file($xmlPath);
    $items = [];
    foreach ($xml->tournament as $t) {
        if ($discipline !== '' && (string)$t->discipline !== $discipline) continue;
        if ($day !== '' && (string)$t->day !== $day) continue;
        if ($format !== '' && (string)$t->format !== $format) continue;
        $items[] = $t;
    }

    if (empty($items)) {
        return '<div class="booking-item-card text-center py-4 text-secondary">По выбранным фильтрам турниров не найдено.</div>';
    }

    $html = '<div class="d-flex flex-column gap-3">';
    foreach ($items as $t) {
        $isOpen = ((string)$t->status === 'Открыта');
        $statusColor = $isOpen ? '#4ade80' : 'var(--text-muted)';
        $btn = $isOpen
            ? '<button type="button" class="btn btn-cyber-outline btn-sm px-4 w-100 js-register-tournament" data-title="' . htmlspecialchars($t->title) . '" data-discipline="' . htmlspecialchars($t->discipline) . '" data-date="' . htmlspecialchars($t->date . ' ' . $t->time) . '">Участвовать</button>'
            : '<button type="button" class="btn btn-cyber-outline btn-sm px-4 w-100" disabled>Скоро</button>';

        $html .= '
        <div class="schedule-card d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 px-4 py-3">
            <div class="schedule-col-date">
                <div class="fw-bold">' . htmlspecialchars($t->date) . ' | ' . htmlspecialchars($t->time) . '</div>
                <div class="booking-sublabel">' . htmlspecialchars($t->day) . '</div>
            </div>
            <div class="schedule-col-title flex-grow-1">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <span class="discipline-badge">' . htmlspecialchars($t->discipline) . '</span>
                    <span class="fw-bold fs-6">' . htmlspecialchars($t->title) . '</span>
                </div>
                <div class="booking-sublabel mt-1">ФОРМАТ: ' . htmlspecialchars($t->format) . '</div>
            </div>
            <div class="schedule-col-prize">
                <div class="fw-semibold">' . htmlspecialchars($t->entry_fee) . ' / <span style="color:#fff;">' . htmlspecialchars($t->prize) . '</span></div>
                <div class="booking-sublabel">ВЗНОС / ПРИЗОВОЙ</div>
            </div>
            <div class="schedule-col-status">
                <div class="fw-semibold" style="color:' . $statusColor . ';">' . htmlspecialchars($t->status) . '</div>
                <div class="booking-sublabel">СТАТУС</div>
            </div>
            <div class="schedule-col-action text-lg-end">' . $btn . '</div>
        </div>';
    }
    $html .= '</div>';

    return $html;
}

// Если файл вызван напрямую через AJAX
if (basename($_SERVER['PHP_SELF']) === 'filter_schedule.php') {
    header('Content-Type: text/html; charset=UTF-8');
    $discipline = trim($_GET['discipline'] ?? '');
    $day        = trim($_GET['day'] ?? '');
    $format     = trim($_GET['format'] ?? '');
    echo renderScheduleHtml($discipline, $day, $format);
    exit;
}