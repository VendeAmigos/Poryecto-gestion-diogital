#!/usr/bin/env bash
set -euo pipefail

PROJECT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$PROJECT_DIR"

if [[ ! -f ".env" ]]; then
  echo "Falta .env. Copia .env.example a .env y coloca contraseñas seguras:"
  echo "  cp .env.example .env && nano .env"
  exit 1
fi

set -a
# shellcheck disable=SC1091
source ".env"
set +a

WORDPRESS_URL="${WORDPRESS_URL:-https://fkoffd.afotica.com}"
WP_ADMIN_USER="${WP_ADMIN_USER:-daniel_fkoffd}"
WP_ADMIN_PASSWORD="${WP_ADMIN_PASSWORD:-}"
WP_ADMIN_EMAIL="${WP_ADMIN_EMAIL:-daniel@fkoffd.com}"

if docker compose version >/dev/null 2>&1; then
  COMPOSE_CMD=(docker compose)
else
  COMPOSE_CMD=(docker-compose)
fi

echo "1. Levantando contenedores MariaDB y WordPress..."
"${COMPOSE_CMD[@]}" up -d

WP_CONTAINER="$("${COMPOSE_CMD[@]}" ps -q wordpress)"
if [[ -z "$WP_CONTAINER" ]]; then
  echo "No se encontró el contenedor wordpress."
  exit 1
fi

WP_NETWORK="$(docker inspect -f '{{range $k,$v := .NetworkSettings.Networks}}{{$k}}{{end}}' "$WP_CONTAINER" | head -n1)"
WP_UID_GID="$(docker exec "$WP_CONTAINER" id -u www-data):$(docker exec "$WP_CONTAINER" id -g www-data)"
STAGE_DIR="/var/www/html/wp-content/.fkoffd-staging"

run_wp() {
  docker run --rm --user "$WP_UID_GID" --volumes-from "$WP_CONTAINER" --network "$WP_NETWORK" \
    -e "WORDPRESS_DB_HOST=db:3306" \
    -e "WORDPRESS_DB_NAME=${WORDPRESS_DB_NAME:-wordpress}" \
    -e "WORDPRESS_DB_USER=${WORDPRESS_DB_USER:-wordpress}" \
    -e "WORDPRESS_DB_PASSWORD=${WORDPRESS_DB_PASSWORD}" \
    wordpress:cli "$@"
}

echo "2. Esperando a que WordPress y MariaDB respondan..."
for i in $(seq 1 20); do
  if docker exec "$WP_CONTAINER" test -f /var/www/html/wp-config.php; then
    break
  fi
  sleep 2
done

echo "3. Copiando plugins propios, assets y plantilla Elementor..."
docker exec "$WP_CONTAINER" rm -rf "$STAGE_DIR"
docker exec "$WP_CONTAINER" mkdir -p "$STAGE_DIR" /var/www/html/wp-content/uploads /var/www/html/wp-content/languages /var/www/html/wp-content/upgrade /var/www/html/wp-content/plugins /var/www/html/wp-content/themes
docker cp "$PROJECT_DIR/plugins-zip/fkoffd-rentabilidad-proyectos.zip" "${WP_CONTAINER}:${STAGE_DIR}/fkoffd-rentabilidad-proyectos.zip"
docker cp "$PROJECT_DIR/plugins-zip/fkoffd-control-meta-ads.zip" "${WP_CONTAINER}:${STAGE_DIR}/fkoffd-control-meta-ads.zip"
docker cp "$PROJECT_DIR/elementor-templates/fkoffd-inicio.json" "${WP_CONTAINER}:${STAGE_DIR}/fkoffd-inicio.json"
docker cp "$PROJECT_DIR/elementor-templates/import-page.php" "${WP_CONTAINER}:${STAGE_DIR}/import-page.php"
docker cp "$PROJECT_DIR/assets/fkoffd-showcase-3d.jpg" "${WP_CONTAINER}:${STAGE_DIR}/fkoffd-showcase-3d.jpg"
docker cp "$PROJECT_DIR/assets/fkoffd-branding-prints.jpg" "${WP_CONTAINER}:${STAGE_DIR}/fkoffd-branding-prints.jpg"
docker cp "$PROJECT_DIR/assets/fkoffd-hero-chrome.png" "${WP_CONTAINER}:${STAGE_DIR}/fkoffd-hero-chrome.png"
docker cp "$PROJECT_DIR/assets/fkoffd-riso-halftone.jpg" "${WP_CONTAINER}:${STAGE_DIR}/fkoffd-riso-halftone.jpg"
docker cp "$PROJECT_DIR/logo.svg" "${WP_CONTAINER}:/var/www/html/wp-content/uploads/fkoffd-logo.svg"

EPRO_ZIP="$(find "$PROJECT_DIR" -maxdepth 1 -name 'elementor-pro*.zip' | head -n1 || true)"
if [[ -n "$EPRO_ZIP" ]]; then
  docker cp "$EPRO_ZIP" "${WP_CONTAINER}:${STAGE_DIR}/elementor-pro.zip"
fi

docker exec "$WP_CONTAINER" chown -R www-data:www-data /var/www/html/wp-content

echo "4. Instalando/configurando WordPress en ${WORDPRESS_URL}..."
if ! run_wp wp core is-installed >/dev/null 2>&1; then
  if [[ -z "$WP_ADMIN_PASSWORD" || "$WP_ADMIN_PASSWORD" == CAMBIA_* ]]; then
    echo "Configura WP_ADMIN_PASSWORD en .env antes de instalar WordPress en producción."
    exit 1
  fi
  run_wp wp core install \
    --url="$WORDPRESS_URL" \
    --title="FK OFF D — Arquitectura Web & Branding" \
    --admin_user="$WP_ADMIN_USER" \
    --admin_password="$WP_ADMIN_PASSWORD" \
    --admin_email="$WP_ADMIN_EMAIL" \
    --skip-email
fi

run_wp wp option update home "$WORDPRESS_URL"
run_wp wp option update siteurl "$WORDPRESS_URL"
run_wp wp language core install es_ES --activate || true
run_wp wp rewrite structure "/%postname%/" --hard

echo "5. Instalando Hello Elementor, Elementor y los 2 plugins FK OFF D..."
run_wp wp theme install hello-elementor --activate
run_wp wp plugin install elementor --activate
if [[ -n "$EPRO_ZIP" ]]; then
  run_wp wp plugin install "${STAGE_DIR}/elementor-pro.zip" --activate --force
else
  echo "AVISO: No se encontró elementor-pro*.zip en $PROJECT_DIR. Súbelo en wp-admin -> Plugins -> Añadir nuevo o cópialo por scp."
fi
run_wp wp plugin install "${STAGE_DIR}/fkoffd-rentabilidad-proyectos.zip" --activate --force
run_wp wp plugin install "${STAGE_DIR}/fkoffd-control-meta-ads.zip" --activate --force
run_wp wp option update elementor_experiment-container active
run_wp wp option update elementor_unfiltered_files_upload 1

echo "6. Publicando portada FK OFF D en Elementor..."
run_wp php "${STAGE_DIR}/import-page.php"
run_wp wp elementor flush-css || true

if [[ "${1:-}" == "--seed-casos" ]]; then
  echo "7. Sembrando los 6 casos de prueba en la base de datos..."
  run_wp wp eval '
  global $wpdb;
  $rt = fkoffd_rent_table_name();
  $at = fkoffd_ads_table_name();
  if ((int)$wpdb->get_var("SELECT COUNT(*) FROM $rt") === 0) {
    $wpdb->insert($rt, array("proyecto"=>"Galería Nómada — Web + Branding","cliente"=>"Sofía M.","tipo_servicio"=>"Branding + Web","ingreso_pactado"=>15000,"costo_externo"=>1210,"horas_reales"=>25,"costo_hora"=>220,"estado"=>"Entregado"));
    $wpdb->insert($rt, array("proyecto"=>"Escultura 3D Interactive","cliente"=>"Taller Arista","tipo_servicio"=>"Visualizador 3D","ingreso_pactado"=>9500,"costo_externo"=>1800,"horas_reales"=>28,"costo_hora"=>230,"estado"=>"En curso"));
    $wpdb->insert($rt, array("proyecto"=>"Tatuaje Autor — Retoque + Ads","cliente"=>"Estudio Kó","tipo_servicio"=>"Branding + Web","ingreso_pactado"=>4000,"costo_externo"=>1500,"horas_reales"=>18,"costo_hora"=>200,"estado"=>"Cerrado"));
  }
  if ((int)$wpdb->get_var("SELECT COUNT(*) FROM $at") === 0) {
    $wpdb->insert($at, array("campana"=>"Prints Edición Limitada","cliente_artista"=>"Luna Gráfica","objetivo"=>"Venta de Obra / Prints","inversion_mxn"=>3000,"leads_recibidos"=>40,"ventas_cerradas"=>8,"ingresos_mxn"=>12800,"estado"=>"Activa"));
    $wpdb->insert($at, array("campana"=>"Esculturas de Bronce 3D","cliente_artista"=>"Atelier Kó","objetivo"=>"Comisiones","inversion_mxn"=>2500,"leads_recibidos"=>25,"ventas_cerradas"=>2,"ingresos_mxn"=>4500,"estado"=>"Activa"));
    $wpdb->insert($at, array("campana"=>"Prueba Segmentación Fría","cliente_artista"=>"Estudio Tinta Norte","objetivo"=>"Tráfico a Catálogo 3D","inversion_mxn"=>1200,"leads_recibidos"=>0,"ventas_cerradas"=>0,"ingresos_mxn"=>0,"estado"=>"Pausada"));
  }
  echo "6 casos sembrados.\n";
  '
fi

docker exec "$WP_CONTAINER" rm -rf "$STAGE_DIR"
docker exec "$WP_CONTAINER" chown -R www-data:www-data /var/www/html/wp-content
echo "Despliegue completado en ${WORDPRESS_URL}"
