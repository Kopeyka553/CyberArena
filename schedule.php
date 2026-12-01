<?php
require_once 'api/filter_schedule.php';

// Собираем уникальные значения для селектов прямо из XML
$disciplines = [];
$days = [];
$formats = [];

$xmlPath = __DIR__ . '/data/schedule.xml';
if (file_exists($xmlPath)) {
    $xml = simplexml_load_file($xmlPath);
    if ($xml && isset($xml->tournament)) {
        foreach ($xml->tournament as $t) {
            $disciplines[(string)$t->discipline] = true;
            $days[(string)$t->day] = true;
            $formats[(string)$t->format] = true;
        }
    }
}

$initialScheduleHtml = renderScheduleHtml();

$pageTitle = 'Расписание турниров — CyberArena';
require_once 'includes/header.php';
?>

<section class="py-5">
    <div class="container">
        <h1 class="section-title mb-4">
            РАСПИСАНИЕ ТУРНИРОВ И<br>МЕРОПРИЯТИЙ
        </h1>

        <!-- Панель фильтров -->
        <div class="cyber-card p-4 mb-4">
            <div class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label for="filterDiscipline" class="form-label cyber-label">Дисциплина</label>
                    <select id="filterDiscipline" class="form-select cyber-input">
                        <option value="">Все дисциплины</option>
                        <?php foreach (array_keys($disciplines) as $d): ?>
                            <option value="<?= htmlspecialchars($d) ?>"><?= htmlspecialchars($d) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-3">
                    <label for="filterDay" class="form-label cyber-label">День недели</label>
                    <select id="filterDay" class="form-select cyber-input">
                        <option value="">Любой день</option>
                        <?php foreach (array_keys($days) as $day): ?>
                            <option value="<?= htmlspecialchars($day) ?>"><?= htmlspecialchars($day) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-3">
                    <label for="filterFormat" class="form-label cyber-label">Формат</label>
                    <select id="filterFormat" class="form-select cyber-input">
                        <option value="">Все форматы</option>
                        <?php foreach (array_keys($formats) as $f): ?>
                            <option value="<?= htmlspecialchars($f) ?>"><?= htmlspecialchars($f) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-3">
                    <button type="button" id="resetFilters" class="btn btn-cyber-outline w-100 py-2">
                        Сброс фильтров
                    </button>
                </div>
            </div>
        </div>

        <!-- Список турниров (сюда подгружается результат XSLT) -->
        <div id="scheduleContainer" class="mb-5">
            <?= $initialScheduleHtml ?>
        </div>

        <!-- Правила участия -->
        <div class="cyber-card p-4 p-md-5">
            <h2 class="h4 fw-bold text-center mb-4">Правила участия</h2>
            <div class="row g-4 text-secondary small mb-4">
                <div class="col-md-6">
                    <ul class="mb-0 d-flex flex-column gap-2">
                        <li><strong class="text-white">Явка и чек-ин:</strong> прибыть в клуб необходимо минимум за 30 минут до начала турнира для подтверждения состава.</li>
                        <li><strong class="text-white">Девайсы:</strong> разрешается использовать собственные мышь, клавиатуру, коврик и наушники.</li>
                    </ul>
                </div>
                <div class="col-md-6">
                    <ul class="mb-0 d-flex flex-column gap-2">
                        <li><strong class="text-white">Честная игра:</strong> любые читы, макросы и сторонний софт ведут к мгновенной дисквалификации и бану в клубе.</li>
                        <li><strong class="text-white">Выплата призовых:</strong> призовой фонд распределяется сразу после финала на баланс клуба или по реквизитам капитана.</li>
                    </ul>
                </div>
            </div>

            <div class="text-center">
                <button type="button" class="btn btn-link text-decoration-none p-0 fw-semibold"
                        style="color: var(--accent);"
                        data-bs-toggle="modal" data-bs-target="#rulesModal">
                    Полный регламент турниров
                </button>
            </div>
        </div>
    </div>
</section>

<!-- Модалка записи на турнир -->
<div class="modal fade" id="tournamentRegModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content cyber-card border-secondary">
            <div class="modal-header border-bottom border-secondary border-opacity-25">
                <h5 class="modal-title fw-bold">Запись на турнир</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Закрыть"></button>
            </div>
            <div class="modal-body">
                <p class="small text-secondary mb-3">
                    Турнир: <strong class="text-white" id="modalTourTitle"></strong><br>
                    Дата: <span class="text-white" id="modalTourDate"></span>
                </p>

                <div id="tourRegAlert" class="alert py-2 px-3 small d-none"></div>

                <?php if (empty($_SESSION['user_id'])): ?>
                    <div class="alert alert-warning py-2 px-3 small mb-0">
                        Чтобы записаться на турнир, <a href="login.php" class="alert-link">войдите в аккаунт</a>.
                    </div>
                <?php else: ?>
                    <form id="tourRegForm">
                        <input type="hidden" name="tournament_id" id="modalTourId">
                        <div class="mb-3">
                            <label class="form-label cyber-label">Никнейм / Название команды</label>
                            <input type="text" name="team_name" class="form-control cyber-input" value="<?= htmlspecialchars($_SESSION['login'] ?? '') ?>" maxlength="100" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label cyber-label">Контакт (Telegram или телефон)</label>
                            <input type="text" name="contact" class="form-control cyber-input" placeholder="@username или +7..." maxlength="100" required>
                        </div>
                        <button type="submit" class="btn btn-cyber w-100 py-2">Подтвердить участие</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Модалка полного регламента -->
<div class="modal fade" id="rulesModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content cyber-card border-secondary">
            <div class="modal-header border-bottom border-secondary border-opacity-25">
                <h5 class="modal-title fw-bold">Регламент турниров CyberArena</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Закрыть"></button>
            </div>
            <div class="modal-body small text-secondary d-flex flex-column gap-2">
                <p><strong class="text-white">1. Правило киберспортивного клуба</strong> Не упоминать о киберспортивном клубе</p>
                <p><strong class="text-white">2. Правило киберспортивного клуба</strong> Не упоминать нигде о киберспортивном клубе</p>
                <p><strong class="text-white">3. Возрастные ограничения:</strong> к участию допускаются игроки от 14 лет (для ночных турниров — строго 18+ при предъявлении паспорта).</p>
                <p><strong class="text-white">4. Опоздания:</strong> техническое поражение засчитывается, если игрок или команда не готовы к старту спустя 15 минут после объявления матча.</p>
                <p><strong class="text-white">5. Поведение:</strong> оскорбления соперников, судей и порча имущества клуба караются дисквалификацией без возврата взноса.</p>
                <p class="mb-0"><strong class="text-white">6. Спорные ситуации:</strong> финальное решение по паузам, переигровкам и багам принимает главный судья турнира.</p>
            </div>
        </div>
    </div>
</div>

<script>
$(function () {
    let currentRequest = null;

    function loadSchedule() {
        if (currentRequest && currentRequest.readyState !== 4) {
            currentRequest.abort();
        }

        currentRequest = $.ajax({
            url: 'api/filter_schedule.php',
            method: 'GET',
            data: {
                discipline: $('#filterDiscipline').val(),
                day: $('#filterDay').val(),
                format: $('#filterFormat').val()
            },
            dataType: 'html'
        })
        .done(function (html) {
            $('#scheduleContainer').html(html);
        })
        .fail(function (jqXHR, textStatus) {
            if (textStatus === 'abort') return;
            $('#scheduleContainer').html(
                '<div class="alert alert-danger small mb-0">Ошибка загрузки расписания. Попробуйте обновить страницу.</div>'
            );
        });
    }

    $('#filterDiscipline, #filterDay, #filterFormat').on('change', loadSchedule);

    $('#resetFilters').on('click', function () {
        $('#filterDiscipline, #filterDay, #filterFormat').val('');
        loadSchedule();
    });

    const regModalEl = document.getElementById('tournamentRegModal');
    const regModal = new bootstrap.Modal(regModalEl);

    $('#scheduleContainer').on('click', '.js-register-tournament', function () {
        const $btn = $(this);
        $('#modalTourId').val($btn.data('id'));
        $('#modalTourTitle').text($btn.data('title') + ' (' + $btn.data('discipline') + ')');
        $('#modalTourDate').text($btn.data('date'));
        $('#tourRegAlert').addClass('d-none').removeClass('alert-success alert-danger').text('');
        $('#tourRegForm').removeClass('d-none');
        regModal.show();
    });

    $('#tourRegForm').on('submit', function (e) {
        e.preventDefault();
        const $form = $(this);
        const $alert = $('#tourRegAlert');

        $.ajax({
            url: 'api/enroll.php',
            method: 'POST',
            data: $form.serialize(),
            dataType: 'json'
        })
        .done(function (res) {
            $alert.removeClass('d-none alert-danger').addClass('alert-success').text(res.message);
            $form.addClass('d-none');
        })
        .fail(function (jqXHR) {
            const msg = (jqXHR.responseJSON && jqXHR.responseJSON.message)
                ? jqXHR.responseJSON.message
                : 'Ошибка соединения с сервером.';
            $alert.removeClass('d-none alert-success').addClass('alert-danger').text(msg);
        });
    });
});
</script>

<?php require_once 'includes/footer.php'; ?>