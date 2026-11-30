param([switch]$SoloPagina)
$ErrorActionPreference = "Stop"

$ProjectDir = Split-Path -Parent $MyInvocation.MyCommand.Path
$WpContainer = (docker ps --filter "ancestor=wordpress:latest" --format "{{.Names}}" | Select-Object -First 1)
if (-not $WpContainer) {
    $WpContainer = (docker ps --filter "name=wordpress" --format "{{.Names}}" | Select-Object -First 1)
}
if (-not $WpContainer) {
    throw "No se encontró ningún contenedor de WordPress corriendo."
}

$WpNetwork = (docker inspect -f '{{range $k,$v := .NetworkSettings.Networks}}{{$k}}{{end}}' $WpContainer).Trim()
$WpUidGid = ((docker exec $WpContainer id -u www-data).Trim() + ":" + (docker exec $WpContainer id -g www-data).Trim())
$WpDbEnvs = @(docker inspect -f '{{range .Config.Env}}{{println .}}{{end}}' $WpContainer | Where-Object { $_ -match '^WORDPRESS_DB_' })
$WpEnvArgs = @()
foreach ($kv in $WpDbEnvs) {
    $WpEnvArgs += "-e"
    $WpEnvArgs += $kv.Trim()
}

Write-Host "Contenedor WordPress: $WpContainer (Red: $WpNetwork, UID:GID: $WpUidGid)" -ForegroundColor Cyan

$StageDir = "/var/www/html/wp-content/.fkoffd-staging"

function Invoke-WpCli {
    param([Parameter(Mandatory = $true)][string[]]$WpArgs)
    $allArgs = @("run", "--rm", "--user", $WpUidGid, "--volumes-from", $WpContainer, "--network", $WpNetwork) + $WpEnvArgs + @("wordpress:cli") + $WpArgs
    & docker @allArgs
    if ($LASTEXITCODE -ne 0) {
        throw "Falló WP-CLI: $($WpArgs -join ' ')"
    }
}

Write-Host "1. Copiando archivos al volumen compartido..." -ForegroundColor Yellow
docker exec $WpContainer rm -rf $StageDir
docker exec $WpContainer mkdir -p "$StageDir" "/var/www/html/wp-content/uploads" "/var/www/html/wp-content/languages" "/var/www/html/wp-content/upgrade" "/var/www/html/wp-content/plugins" "/var/www/html/wp-content/themes"
docker cp "$ProjectDir\elementor-templates\fkoffd-inicio.json" "${WpContainer}:${StageDir}/fkoffd-inicio.json"
docker cp "$ProjectDir\elementor-templates\import-page.php" "${WpContainer}:${StageDir}/import-page.php"
docker cp "$ProjectDir\assets\fkoffd-showcase-3d.jpg" "${WpContainer}:${StageDir}/fkoffd-showcase-3d.jpg"
docker cp "$ProjectDir\assets\fkoffd-branding-prints.jpg" "${WpContainer}:${StageDir}/fkoffd-branding-prints.jpg"
docker cp "$ProjectDir\assets\fkoffd-hero-chrome.png" "${WpContainer}:${StageDir}/fkoffd-hero-chrome.png"
docker cp "$ProjectDir\assets\fkoffd-riso-halftone.jpg" "${WpContainer}:${StageDir}/fkoffd-riso-halftone.jpg"
docker cp "$ProjectDir\logo.svg" "${WpContainer}:/var/www/html/wp-content/uploads/fkoffd-logo.svg"

if (-not $SoloPagina) {
    docker cp "$ProjectDir\plugins-src" "${WpContainer}:${StageDir}/plugins-src"
    docker cp "$ProjectDir\tests\verify-plugins.php" "${WpContainer}:${StageDir}/verify-plugins.php"
    docker cp "$ProjectDir\tests\test-crud-wp.php" "${WpContainer}:${StageDir}/test-crud-wp.php"
    docker cp "$ProjectDir\elementor-pro-2-a4md09-xijsac (3).zip" "${WpContainer}:${StageDir}/elementor-pro.zip"
    docker cp "$ProjectDir\plugins-zip\fkoffd-rentabilidad-proyectos.zip" "${WpContainer}:${StageDir}/fkoffd-rentabilidad-proyectos.zip"
    docker cp "$ProjectDir\plugins-zip\fkoffd-control-meta-ads.zip" "${WpContainer}:${StageDir}/fkoffd-control-meta-ads.zip"
}

docker exec $WpContainer chown -R www-data:www-data /var/www/html/wp-content

if (-not $SoloPagina) {
    Write-Host "2. Verificando sintaxis PHP y los 6 casos + ceros..." -ForegroundColor Yellow
    docker exec $WpContainer php "${StageDir}/verify-plugins.php"
    if ($LASTEXITCODE -ne 0) { throw "Falló la verificación PHP de los plugins." }

    Write-Host "3. Configurando WordPress en español..." -ForegroundColor Yellow
    $prevPref = $ErrorActionPreference
    $ErrorActionPreference = "Continue"
    $checkArgs = @("run", "--rm", "--user", $WpUidGid, "--volumes-from", $WpContainer, "--network", $WpNetwork) + $WpEnvArgs + @("wordpress:cli", "wp", "core", "is-installed")
    & docker @checkArgs 2>&1 | Out-Null
    $isInstalledExit = $LASTEXITCODE
    $ErrorActionPreference = $prevPref

    if ($isInstalledExit -ne 0) {
        Invoke-WpCli @("wp", "core", "install", "--url=http://localhost:8080", "--title=FK OFF D - Arquitectura Web y Branding", "--admin_user=daniel_fkoffd", "--admin_password=Fkoffd2026!Local", "--admin_email=daniel@fkoffd.com", "--skip-email")
    }

    try { Invoke-WpCli @("wp", "language", "core", "install", "es_ES", "--activate") } catch {}
    Invoke-WpCli @("wp", "rewrite", "structure", "/%postname%/", "--hard")

    Write-Host "4. Instalando Hello Elementor, Elementor, Elementor Pro y los 2 plugins..." -ForegroundColor Yellow
    Invoke-WpCli @("wp", "theme", "install", "hello-elementor", "--activate")
    Invoke-WpCli @("wp", "plugin", "install", "elementor", "--activate")
    Invoke-WpCli @("wp", "plugin", "install", "${StageDir}/elementor-pro.zip", "--activate", "--force")
    Invoke-WpCli @("wp", "plugin", "install", "${StageDir}/fkoffd-rentabilidad-proyectos.zip", "--activate", "--force")
    Invoke-WpCli @("wp", "plugin", "install", "${StageDir}/fkoffd-control-meta-ads.zip", "--activate", "--force")
    Invoke-WpCli @("wp", "option", "update", "elementor_experiment-container", "active")
    Invoke-WpCli @("wp", "option", "update", "elementor_unfiltered_files_upload", "1")
    Invoke-WpCli @("wp", "db", "tables", "--all-tables", "*fkoffd*")

    Write-Host "5. Probando CRUD en base de datos y permisos..." -ForegroundColor Yellow
    $crudArgs = @("run", "--rm", "--user", $WpUidGid, "--volumes-from", $WpContainer, "--network", $WpNetwork) + $WpEnvArgs + @("wordpress:cli", "php", "${StageDir}/test-crud-wp.php")
    & docker @crudArgs
    if ($LASTEXITCODE -ne 0) { throw "Falló test-crud-wp.php" }
}

Write-Host "Publicando página de marca personal FK OFF D (CSS 3D + Acid Editorial)..." -ForegroundColor Yellow
$importArgs = @("run", "--rm", "--user", $WpUidGid, "--volumes-from", $WpContainer, "--network", $WpNetwork) + $WpEnvArgs + @("wordpress:cli", "php", "${StageDir}/import-page.php")
& docker @importArgs
if ($LASTEXITCODE -ne 0) { throw "Falló import-page.php" }

try {
    Invoke-WpCli @("wp", "elementor", "flush-css")
} catch {
    Write-Host "Aviso: flush-css opcional omitido." -ForegroundColor DarkYellow
}

Write-Host "Limpiando staging y verificando HTTP de la portada..." -ForegroundColor Yellow
docker exec $WpContainer rm -rf $StageDir
docker exec $WpContainer chown -R www-data:www-data /var/www/html/wp-content

$res = Invoke-WebRequest -UseBasicParsing -Uri "http://localhost:8080/" -TimeoutSec 15
$h = $res.Content
$okChrome = $h -match "fkoffd-hero-chrome\.png"
$okRiso   = $h -match "fkoffd-riso-halftone"
$ok3dCss  = $h -match "preserve-3d"
$okForm   = $h -match "elementor-form"
Write-Host ("HTTP=" + $res.StatusCode + " BYTES=" + $h.Length + " CHROME=" + $okChrome + " RISO=" + $okRiso + " CSS3D=" + $ok3dCss + " FORM=" + $okForm) -ForegroundColor Cyan
if ($res.StatusCode -ne 200 -or -not $okChrome -or -not $okRiso -or -not $ok3dCss -or ($h -match "Fatal error")) {
    throw "Falló la verificación HTTP de portada."
}
Write-Host "¡Portada 3D publicada correctamente en http://localhost:8080!" -ForegroundColor Green
