#Requires -Version 5.1
<#
    Управление локальным стендом журнала «Вестник ВКУ имени С. Аманжолова».
    Под капотом Docker Compose, скрипт лишь делает работу с ним предсказуемой.

    .\run.ps1            запустить стенд
    .\run.ps1 -Stop      остановить, сохранив базу и файлы
    .\run.ps1 -Status    что сейчас работает
    .\run.ps1 -Logs      логи (по умолчанию OJS; -Service db|cron|jobs|mail|backup, -Follow)
    .\run.ps1 -Backup    снять копию базы и файлов прямо сейчас
    .\run.ps1 -Rebuild   пересоздать контейнеры, не трогая данные
    .\run.ps1 -RestoreCheck  поднять сайт из свежей копии на :8082 и сверить с рабочим
#>
[CmdletBinding()]
param(
    [switch]$Stop,
    [switch]$Status,
    [switch]$Logs,
    [switch]$Backup,
    [switch]$Rebuild,
    [switch]$RestoreCheck,
    [ValidateSet('ojs', 'db', 'cron', 'jobs', 'mail', 'backup')]
    [string]$Service = 'ojs',
    [switch]$Follow,
    [int]$Lines = 50
)

$ErrorActionPreference = 'Stop'
Set-Location -Path $PSScriptRoot

$PortalUrl = 'http://localhost:8081'
$MailUrl = 'http://localhost:8025'

function Write-Step { param([string]$Text) Write-Host "==> $Text" -ForegroundColor Cyan }
function Write-Ok { param([string]$Text) Write-Host "    $Text" -ForegroundColor Green }
function Write-Warn { param([string]$Text) Write-Host "    $Text" -ForegroundColor Yellow }
function Write-Bad { param([string]$Text) Write-Host "    $Text" -ForegroundColor Red }

function Test-DockerAlive {
    try {
        $null = docker version --format '{{.Server.Version}}' 2>$null
        return ($LASTEXITCODE -eq 0)
    }
    catch {
        return $false
    }
}

function Start-DockerDesktop {
    $candidates = @(
        "$env:ProgramFiles\Docker\Docker\Docker Desktop.exe",
        "${env:ProgramFiles(x86)}\Docker\Docker\Docker Desktop.exe"
    )
    foreach ($exe in $candidates) {
        if (Test-Path $exe) {
            Write-Warn 'Docker не отвечает, запускаю Docker Desktop...'
            Start-Process $exe | Out-Null
            return $true
        }
    }
    return $false
}

function Confirm-Docker {
    if (Test-DockerAlive) { return }

    if (-not (Start-DockerDesktop)) {
        Write-Bad 'Docker Desktop не найден. Установите его или запустите вручную.'
        exit 1
    }

    $waited = 0
    while ($waited -lt 180) {
        Start-Sleep -Seconds 5
        $waited += 5
        if (Test-DockerAlive) {
            Write-Host ''
            Write-Ok "Docker поднялся за $waited сек."
            return
        }
        Write-Host '.' -NoNewline
    }
    Write-Host ''
    Write-Bad 'Docker не ответил за три минуты. Откройте Docker Desktop и посмотрите, что с ним.'
    exit 1
}

function Show-Containers {
    docker compose ps --format 'table {{.Name}}\t{{.Status}}'
}

function Test-Portal {
    try {
        $r = Invoke-WebRequest -Uri "$PortalUrl/index/ru" -UseBasicParsing -TimeoutSec 5
        return $r.StatusCode
    }
    catch {
        return 0
    }
}

function Get-DbPassword {
    # Пароль берём из переменных окружения работающего контейнера,
    # чтобы не держать вторую его копию в этом файле.
    $p = docker exec vestnik_ojs_backup printenv DB_PASSWORD 2>$null
    if ($LASTEXITCODE -ne 0) { return $null }
    if (-not $p) { return $null }
    return $p.Trim()
}

# ----------------------------------------------------------------- остановка
if ($Stop) {
    Confirm-Docker
    Write-Step 'Останавливаю стенд'
    docker compose stop
    Write-Ok 'Контейнеры остановлены. База, файлы статей и резервные копии на месте.'
    Write-Ok 'Запустить обратно: .\run.ps1'
    exit 0
}

# ------------------------------------------------------------------- статус
if ($Status) {
    Confirm-Docker
    Write-Step 'Контейнеры'
    Show-Containers

    Write-Step 'Портал'
    $code = Test-Portal
    if ($code -eq 200) {
        Write-Ok "$PortalUrl - отвечает"
        Write-Ok "$MailUrl - почтовый перехватчик"
    }
    elseif ($code -eq 0) {
        Write-Bad "$PortalUrl - не отвечает. Запустите стенд: .\run.ps1"
    }
    else {
        Write-Warn "$PortalUrl - отвечает кодом $code"
    }

    Write-Step 'Последняя резервная копия'
    $last = Get-ChildItem -Path 'backups' -Filter 'db-*.sql.gz' -ErrorAction SilentlyContinue |
        Sort-Object LastWriteTime -Descending | Select-Object -First 1
    if ($last) {
        $age = [int]((Get-Date) - $last.LastWriteTime).TotalHours
        $size = [math]::Round($last.Length / 1MB, 1)
        Write-Ok "$($last.Name), $size МБ, $age ч. назад"
    }
    else {
        Write-Warn 'копий пока нет'
    }
    exit 0
}

# --------------------------------------------------------------------- логи
if ($Logs) {
    Confirm-Docker
    Write-Step "Логи: $Service"

    # Планировщик, очередь и резервное копирование пишут не в stdout, а в файл.
    if ($Service -eq 'cron') {
        docker exec vestnik_ojs_cron tail -n $Lines /var/www/files/scheduler.log
        exit 0
    }
    if ($Service -eq 'jobs') {
        docker exec vestnik_ojs_jobs tail -n $Lines /var/www/files/jobs.log
        exit 0
    }
    if ($Service -eq 'backup') {
        docker exec vestnik_ojs_backup tail -n $Lines /backups/backup.log
        exit 0
    }

    if ($Follow) {
        docker compose logs --tail $Lines --follow $Service
    }
    else {
        docker compose logs --tail $Lines $Service
    }
    exit 0
}

# --------------------------------------------------------- резервная копия
if ($Backup) {
    Confirm-Docker
    $pass = Get-DbPassword
    if (-not $pass) {
        Write-Bad 'Контейнер резервного копирования не запущен, пароль взять неоткуда.'
        Write-Bad 'Запустите стенд: .\run.ps1'
        exit 1
    }

    $stamp = Get-Date -Format 'yyyyMMdd-HHmm'
    Write-Step "Снимаю копию ($stamp)"

    # Файлы создаются внутри контейнера сразу в примонтированную папку backups,
    # чтобы двоичные данные не проходили через конвейер PowerShell.
    $dump = "mariadb-dump -h db -u ojs -p'$pass' --single-transaction --quick --default-character-set=utf8mb4 ojs | gzip -9 > /backups/manual-$stamp.sql.gz"
    docker exec vestnik_ojs_backup sh -c $dump
    if ($LASTEXITCODE -ne 0) {
        Write-Bad 'Дамп базы не удался'
        exit 1
    }

    $tar = "tar czf /backups/manual-files-$stamp.tar.gz --exclude=files/usageStats/IPGeoDB.mmdb -C /data files public"
    docker exec vestnik_ojs_backup sh -c $tar
    if ($LASTEXITCODE -ne 0) {
        Write-Bad 'Архив файлов не создан'
        exit 1
    }

    foreach ($name in @("manual-$stamp.sql.gz", "manual-files-$stamp.tar.gz")) {
        $f = Join-Path 'backups' $name
        if (Test-Path $f) {
            $mb = [math]::Round((Get-Item $f).Length / 1MB, 1)
            Write-Ok "$name - $mb МБ"
        }
    }
    exit 0
}

# ------------------------------------------------- репетиция восстановления
#
# Сайт поднимается из свежей копии в отдельной схеме, на отдельных томах и порту
# 8082.
if ($RestoreCheck) {
    Confirm-Docker
    if (-not (Get-DbPassword)) {
        Write-Bad 'Контейнер резервного копирования не запущен. Запустите стенд: .\run.ps1'
        exit 1
    }

    # Коды возврата docker проверяются явно.
    $ErrorActionPreference = 'Continue'

    & $PSCommandPath -Backup
    if ($LASTEXITCODE -ne 0) { exit 1 }
    $dumpFile = Get-ChildItem 'backups' -Filter 'manual-2*.sql.gz' | Sort-Object Name -Descending | Select-Object -First 1
    $stamp = $dumpFile.Name -replace '^manual-(.+)\.sql\.gz$', '$1'
    $filesName = "manual-files-$stamp.tar.gz"

    $schema = 'ojs_restore_check'
    $container = 'vestnik_restore_check'
    $volFiles = 'vestnik_restore_files'
    $volPublic = 'vestnik_restore_public'
    $restoreUrl = 'http://localhost:8082'
    $configCopy = Join-Path $PSScriptRoot 'backups\restore-check-config.inc.php'
    $failed = @()

    function Invoke-RootSql([string]$Sql) {
        $Sql | docker exec -i vestnik_ojs_db sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" -N'
    }

    function Remove-RestoreStand {
        docker rm -f $container 2>$null | Out-Null
        docker volume rm $volFiles $volPublic 2>$null | Out-Null
        Invoke-RootSql "drop database if exists $schema;" | Out-Null
        Remove-Item $configCopy -ErrorAction SilentlyContinue
    }

    try {
        Remove-RestoreStand

        Write-Step "База из $($dumpFile.Name) в отдельную схему $schema"
        Invoke-RootSql "create database $schema character set utf8mb4 collate utf8mb4_general_ci; grant all privileges on $schema.* to 'ojs'@'%';" | Out-Null
        docker exec vestnik_ojs_backup sh -c "gunzip -c /backups/$($dumpFile.Name) | mariadb -h db -u ojs -p`"`$DB_PASSWORD`" --default-character-set=utf8mb4 $schema"
        if ($LASTEXITCODE -ne 0) { throw 'дамп не загрузился' }

        Write-Step "Файлы из $filesName во временные тома"
        docker volume create $volFiles | Out-Null
        docker volume create $volPublic | Out-Null
        docker run --rm -v "${volFiles}:/r/files" -v "${volPublic}:/r/public" -v "$PSScriptRoot\backups:/b:ro" mariadb:11.4 `
            sh -c "tar xzf /b/$filesName -C /r && chown -R 33:33 /r/files /r/public"
        if ($LASTEXITCODE -ne 0) { throw 'архив файлов не распаковался' }

        # Тот же конфиг, но другая схема и адрес. Без BOM: первая строка
        # конфига - защитный комментарий, BOM её сломал бы.
        $config = Get-Content (Join-Path $PSScriptRoot 'config.inc.php') -Raw
        $config = $config -replace '(?m)^name = ojs\s*$', "name = $schema"
        $config = $config -replace 'base_url = "http://localhost:8081"', "base_url = `"$restoreUrl`""
        [IO.File]::WriteAllText($configCopy, $config, (New-Object Text.UTF8Encoding $false))

        Write-Step "Временный сайт на $restoreUrl"
        docker run -d --name $container --network vestnik_default -p 8082:80 `
            -v "${volFiles}:/var/www/files" -v "${volPublic}:/var/www/html/public" `
            -v "${configCopy}:/var/www/html/config.inc.php" `
            -v "$PSScriptRoot\docker\php-uploads.ini:/usr/local/etc/php/conf.d/zz-uploads.ini:ro" `
            -v "$PSScriptRoot\docker\apache-security.conf:/etc/apache2/conf-enabled/zz-security.conf:ro" `
            -v "$PSScriptRoot\ojs\themes\vestnik:/var/www/html/plugins/themes/vestnik" `
            -v "$PSScriptRoot\ojs\plugins\vestnikRules:/var/www/html/plugins/generic/vestnikRules" `
            -v "$PSScriptRoot\ojs\overrides\static-pages-content.tpl:/var/www/html/plugins/generic/staticPages/templates/content.tpl:ro" `
            pkpofficial/ojs:3_5_0-6 | Out-Null
        $code = 0
        for ($i = 0; $i -lt 30 -and $code -ne 200; $i++) {
            Start-Sleep -Seconds 2
            try { $code = (Invoke-WebRequest "$restoreUrl/index/ru" -UseBasicParsing -TimeoutSec 5).StatusCode } catch { $code = 0 }
        }
        if ($code -ne 200) { throw 'временный сайт не ответил' }
        Write-Ok 'отвечает'

        Write-Step 'Количество записей: рабочая база и копия'
        foreach ($table in 'submissions', 'publications', 'issues', 'users', 'publication_galleys', 'submission_files', 'journal_settings', 'email_templates') {
            $pair = Invoke-RootSql "select (select count(*) from ojs.$table), (select count(*) from $schema.$table);"
            $live, $copy = ($pair -split '\s+')
            if ($live -eq $copy) { Write-Ok "$table`: $live" } else { Write-Bad "$table`: $live против $copy"; $failed += $table }
        }

        Write-Step 'Опубликованные PDF: побайтно с рабочим сайтом'
        $galleys = Invoke-RootSql "select j.path, s.submission_id, g.galley_id from $schema.publication_galleys g join $schema.publications p on p.publication_id = g.publication_id join $schema.submissions s on s.current_publication_id = p.publication_id join $schema.journals j on j.journal_id = s.context_id where p.status = 3 and g.submission_file_id is not null;"
        $sha = [Security.Cryptography.SHA256]::Create()
        $pdfCount = 0
        foreach ($line in $galleys) {
            $path, $submissionId, $galleyId = ($line -split '\s+')
            $rel = "/$path/ru/article/download/$submissionId/$galleyId"
            $a = (Invoke-WebRequest "$PortalUrl$rel" -UseBasicParsing -TimeoutSec 30).Content
            $b = (Invoke-WebRequest "$restoreUrl$rel" -UseBasicParsing -TimeoutSec 30).Content
            $isPdf = $b.Length -gt 4 -and [Text.Encoding]::ASCII.GetString($b, 0, 5) -eq '%PDF-'
            $same = [BitConverter]::ToString($sha.ComputeHash($a)) -eq [BitConverter]::ToString($sha.ComputeHash($b))
            if ($isPdf -and $same) { $pdfCount++ } else { Write-Bad "$rel не совпадает"; $failed += $rel }
        }
        Write-Ok "совпали $pdfCount из $(@($galleys).Count)"

        Write-Step 'Публичные страницы и протоколы обнаружения на копии'
        python -I scripts/verify-public-pages.py --base-url $restoreUrl
        if ($LASTEXITCODE -ne 0) { $failed += 'verify-public-pages' }
        python -I scripts/verify-discovery.py --base-url $restoreUrl
        if ($LASTEXITCODE -ne 0) { $failed += 'verify-discovery' }
    }
    catch {
        Write-Bad "Репетиция прервана: $_"
        $failed += 'прерывание'
    }
    finally {
        Write-Step 'Удаляю временный сайт, тома, схему и конфиг'
        Remove-RestoreStand
    }

    if ($failed.Count) {
        Write-Bad ("Восстановление НЕ подтверждено: " + ($failed -join ', '))
        exit 1
    }
    Write-Ok "Восстановление из копии $stamp подтверждено"
    exit 0
}

# ------------------------------------------------------------- пересоздание
if ($Rebuild) {
    Confirm-Docker
    Write-Step 'Пересоздаю контейнеры (данные не трогаются)'
    docker compose pull
    docker compose up -d --force-recreate
    Write-Ok 'Готово. Тома с базой и файлами остались прежними.'
    Write-Ok 'Полную очистку данных этот ключ не делает и делать не будет.'
    exit 0
}

# ------------------------------------------------------------------- запуск
Confirm-Docker
Write-Step 'Запускаю стенд'
docker compose up -d
if ($LASTEXITCODE -ne 0) {
    Write-Bad 'Compose вернул ошибку, смотрите вывод выше.'
    exit 1
}

Write-Step 'Жду, пока портал ответит'
$waited = 0
$code = 0
while ($waited -lt 90) {
    $code = Test-Portal
    if ($code -eq 200) { break }
    Start-Sleep -Seconds 3
    $waited += 3
    Write-Host '.' -NoNewline
}
Write-Host ''

if ($code -eq 200) {
    Write-Ok "Портал:              $PortalUrl/index/ru"
    Write-Ok "Серия (пример):      $PortalUrl/tfm/ru"
    Write-Ok "Почта (все письма):  $MailUrl"
    Write-Ok 'Остановить: .\run.ps1 -Stop'
}
else {
    Write-Warn "Портал не ответил за $waited сек. Посмотрите логи: .\run.ps1 -Logs"
    Show-Containers
}
