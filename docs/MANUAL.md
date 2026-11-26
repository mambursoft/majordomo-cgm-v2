# CGM / Nightscout — інструкція

Модуль отримує CGM-дані з Nightscout або Juggluco, поєднує їх із TabCalorie й ін'єкціями інсуліну та показує зведену картину.

## 1. Джерело даних
- Nightscout: NS_URL і NS_SECRET. Запити: /api/v1/entries.json?count=288, /api/v1/treatments.json?count=100. Заголовок API-SECRET: sha1(secret).
- Juggluco: увімкніть eXport web server (порт 17580), вкажіть JUGGLUCO_URL. Ті самі ендпоінти.
- SOURCE = nightscout або juggluco.

## 2. Що зберігається
- cgm_readings — покази за часом (TS, SGV в mg/dL, DELTA, DIRECTION, RAW).
- cgm_treatments — події з Nightscout/Juggluco (вуглеводи, інсулін).
- cgm_injections — фактичні й планові ін'єкції.

## 3. Інтерфейс
- Summary 24h — TIR, TBR, TAR, середній рівень, GMI.
- Графік — локальний PNG через GD: глюкоза, крапки вуглеводів, мітки інсуліну, цільова зона.
- Bolus calculator — корекція (glucose - target) / ISF + carbs / ICR; константи налаштовуються.
- Injections — форма actual/planned, insulin, carbs, status, notes; push pending у Nightscout.

## 4. Події
Методи onCriticalLow, onLow, onNormal, onHigh, onCriticalHigh, onStale. Сповіщення через NOTIFY_SCRIPT (Telegram/SIP/voice), календар через CALENDAR_SCRIPT. Усі пороги — налаштування.

## 5. TabCalorie
Читання таблиці tabcalorie_entries; push формує Meal Bolus/Correction Bolus з API-SECRET.

## 6. Світові практики ЦД1
TIR >= 70%, TBR < 4%, TAR < 25% (ADA 2026), GMI, AGP-подібний вигляд, ICR/ISF-калькулятор, попередження за трендом і прострочені дані (5/20/60/120 хв).

## 7. Запуск
Додайте scripts/cycle_cgm.php до циклів, інтервал POLL_MIN.

## 8. Діагностика
No entries — перевірте URL/токен. Chart render failed — потрібен PHP GD.
## Взаємодія з TabCalorie

- Увімкніть `TABCALORIE_ENABLED` (за замовчуванням увімкнено).
- Модуль читає добові вуглеводи з локальної таблиці `tabcalorie_days` (`DAY_DATE`, `CARBOHYDRATE`) і показує їх у картці TabCalorie та в `summary` як `carbs_today`.
- При наявності таблиці `tabcalorie_entries` страви за останні 2 дні потрапляють у `cgm_treatments` як `Meal Bolus` з дедуплікацією за часом.
- Через `api(op=tabcalorie)` модуль віддає поточні вуглеводи, ХО та глобальні значення TabCalorie.
- TabCalorie, у свою чергу, показує останнє значення глюкози, стан, напрямок і прогноз CGM. Це локальна інтеграція без зовнішніх запитів.