#!/bin/bash

# =====================================================================
#             YTB Downloader - Script de Instalación (Solo Web)
# =====================================================================
# Desarrollador: Bywarrior
# Código: Codex IA
# Servidor de origen: El Tibor Guerrero Mexico
# =====================================================================

# Colores para salida en terminal
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # Sin color

# Limpiar pantalla
clear

echo -e "${GREEN}"
echo "====================================================================="
echo "                 Instalador de YTB Downloader                        "
echo "====================================================================="
echo -e "${NC}"

# 1. Verificar ejecución como root
if [ "$EUID" -ne 0 ]; then
  echo -e "${RED}Error: Este script debe ejecutarse con privilegios de root (usa sudo).${NC}"
  echo -e "Ejemplo: ${YELLOW}sudo ./install.sh${NC}"
  exit 1
fi

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" &>/dev/null && pwd)"

# 2. Configuración de Rutas y Valores por Defecto
echo -e "${BLUE}[1/4] Configuración de Rutas de Instalación${NC}"
echo -e "---------------------------------------------------------------------"

# Ruta Pública
DEFAULT_WEB_PATH="/var/www/html/ytb"
read -p "Ruta para el panel web [/var/www/html/ytb]: " WEB_PATH
WEB_PATH="${WEB_PATH:-$DEFAULT_WEB_PATH}"

echo -e "\n${GREEN}Ruta configurada:${NC}"
echo -e "  Pública: ${YELLOW}$WEB_PATH${NC}"
echo -e "---------------------------------------------------------------------\n"

# 3. Configuración de Seguridad y Contraseña del Panel
echo -e "${BLUE}[2/4] Configuración de Seguridad del Panel Web${NC}"
echo -e "---------------------------------------------------------------------"
echo "Por defecto el panel es de acceso público."
read -p "¿Deseas proteger el panel web con una contraseña? (s/n) [n]: " CONFIRM_PASS
CONFIRM_PASS="${CONFIRM_PASS:-n}"

WEB_PASSWORD=""
if [[ "$CONFIRM_PASS" =~ ^[sS]$ ]]; then
  while [ -z "$WEB_PASSWORD" ]; do
    read -sp "Escribe la contraseña para el acceso web: " WEB_PASSWORD
    echo ""
    if [ -z "$WEB_PASSWORD" ]; then
      echo -e "${RED}La contraseña no puede estar vacía.${NC}"
    fi
  done
  echo -e "${GREEN}Contraseña configurada correctamente.${NC}"
else
  echo -e "${YELLOW}Acceso público configurado (sin contraseña).${NC}"
fi
echo -e "---------------------------------------------------------------------\n"

# 4. Instalación de Paquetes y Dependencias del Sistema
echo -e "${BLUE}[3/4] Instalando Dependencias del Sistema${NC}"
echo -e "---------------------------------------------------------------------"
echo "Buscando e instalando actualizaciones de paquetes requeridos..."

# Detectar gestor de paquetes (Debian/Ubuntu/Zorin)
if [ -f /etc/debian_version ] || [ -f /etc/lsb-release ]; then
  PACKAGES=(apache2 php libapache2-mod-php ffmpeg zip curl python3)
  MISSING_PACKAGES=()

  echo "Comprobando paquetes instalados en el sistema:"
  for pkg in "${PACKAGES[@]}"; do
    if dpkg -s "$pkg" 2>/dev/null | grep -q "Status: install ok installed"; then
      echo -e "  [${GREEN}✓${NC}] $pkg ya está instalado."
    else
      echo -e "  [${RED}✗${NC}] $pkg no está instalado."
      MISSING_PACKAGES+=("$pkg")
    fi
  done

  if [ ${#MISSING_PACKAGES[@]} -gt 0 ]; then
    echo -e "\nInstalando paquetes faltantes: ${YELLOW}${MISSING_PACKAGES[*]}${NC}..."
    apt-get update -qq
    apt-get install -y "${MISSING_PACKAGES[@]}"
  else
    echo -e "\n${GREEN}Todos los paquetes requeridos del sistema ya están instalados.${NC}"
  fi
else
  echo -e "${YELLOW}Advertencia: Sistema operativo no basado en Debian/Ubuntu. Por favor asegúrate de tener instalados: apache2, php, libapache2-mod-php, ffmpeg, zip, curl, python3.${NC}"
fi

# Instalar y actualizar la última versión de yt-dlp desde el repositorio oficial
# (Esto es crítico, ya que las versiones de los repositorios de apt suelen estar rotas)
echo "Instalando la versión más reciente de yt-dlp directamente de GitHub..."
curl -L https://github.com/yt-dlp/yt-dlp/releases/latest/download/yt-dlp -o /usr/local/bin/yt-dlp
chmod a+rx /usr/local/bin/yt-dlp
# Intentar actualizarlo por si acaso
/usr/local/bin/yt-dlp -U 2>/dev/null || true

echo -e "${GREEN}Dependencias instaladas y actualizadas correctamente.${NC}"
echo -e "---------------------------------------------------------------------\n"

# 5. Despliegue de Código y Configuración
echo -e "${BLUE}[4/4] Desplegando archivos del proyecto e inyectando configuración${NC}"
echo -e "---------------------------------------------------------------------"

# Crear directorios
echo "Creando directorios..."
mkdir -p "$WEB_PATH"
mkdir -p "$WEB_PATH/downloads"
mkdir -p "$WEB_PATH/jobs"

# Copiar archivos
echo "Copiando archivos..."
cp "$SCRIPT_DIR/index.php" "$WEB_PATH/"
cp "$SCRIPT_DIR/bot-avatar.jpg" "$WEB_PATH/" 2>/dev/null || true
cp "$SCRIPT_DIR/bot-avatar.png" "$WEB_PATH/" 2>/dev/null || true
cp "$SCRIPT_DIR/favicon.svg" "$WEB_PATH/" 2>/dev/null || true
cp "$SCRIPT_DIR/README.md" "$WEB_PATH/" 2>/dev/null || true
cp "$SCRIPT_DIR/downloads/.htaccess" "$WEB_PATH/downloads/" 2>/dev/null || true

# Configurar contraseña en index.php
if [ -n "$WEB_PASSWORD" ]; then
  echo "Configurando contraseña en el panel web..."
  sed -i "s|\\\$pass = \"\";|\\\$pass = \"$WEB_PASSWORD\";|g" "$WEB_PATH/index.php"
  sed -i "s|\\\$_SESSION\[\"auth\"\] = true;|// \\\$_SESSION\[\"auth\"\] = true;|g" "$WEB_PATH/index.php"
else
  echo "Configurando acceso público (sin contraseña)..."
  sed -i "s|\\\$pass = \".*\";|\\\$pass = \"\";|g" "$WEB_PATH/index.php"
  sed -i "s|// \\\$_SESSION\[\"auth\"\] = true;|\\\$_SESSION\[\"auth\"\] = true;|g" "$WEB_PATH/index.php"
fi

# Detectar usuario Web
WEB_USER=$(ps aux | grep -E '[a]pache|[h]ttpd|[w]ww-data' | grep -v root | head -n 1 | awk '{print $1}')
if [ -z "$WEB_USER" ]; then
  if id "www-data" &>/dev/null; then
    WEB_USER="www-data"
  elif id "apache" &>/dev/null; then
    WEB_USER="apache"
  else
    WEB_USER="www-data"
  fi
fi

# Configurar permisos
echo "Estableciendo permisos del servidor web (Usuario: $WEB_USER)..."
chown -R "$WEB_USER:$WEB_USER" "$WEB_PATH"
find "$WEB_PATH" -type d -exec chmod 775 {} \;
find "$WEB_PATH" -type f -exec chmod 664 {} \;

# Configurar Cron de Limpieza (Auto-elimina descargas viejas de 6 horas)
echo "Configurando Cron de limpieza diaria..."
echo "17 * * * * $WEB_USER find $WEB_PATH/downloads -type f -mmin +360 -delete" > /etc/cron.d/ytb-cleanup
chmod 644 /etc/cron.d/ytb-cleanup

# Preguntar si desea configurar Apache VirtualHost automáticamente
echo -e "---------------------------------------------------------------------"
read -p "¿Deseas crear un archivo VirtualHost en Apache para el sitio? (s/n) [n]: " CONFIRM_VHOST
CONFIRM_VHOST="${CONFIRM_VHOST:-n}"

if [[ "$CONFIRM_VHOST" =~ ^[sS]$ ]]; then
  read -p "Dominio o IP del servidor (ej: ytb.tudominio.com o localhost): " V_DOMAIN
  V_DOMAIN="${V_DOMAIN:-localhost}"
  
  read -p "Puerto de Apache [80]: " V_PORT
  V_PORT="${V_PORT:-80}"

  VHOST_FILE="/etc/apache2/sites-available/ytb.conf"
  
  echo "Creando VirtualHost en $VHOST_FILE..."
  cat > "$VHOST_FILE" <<EOF
<VirtualHost *:$V_PORT>
    ServerName $V_DOMAIN
    DocumentRoot $WEB_PATH

    <Directory $WEB_PATH>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>

    ErrorLog \${APACHE_LOG_DIR}/ytb-error.log
    CustomLog \${APACHE_LOG_DIR}/ytb-access.log combined
</VirtualHost>
EOF

  # Activar configuraciones en Apache
  echo "Activando módulo headers y el sitio en Apache..."
  a2enmod headers &>/dev/null || true
  a2ensite ytb.conf &>/dev/null || true
  systemctl restart apache2 &>/dev/null || systemctl reload apache2 &>/dev/null || true
  echo -e "${GREEN}VirtualHost creado y Apache reiniciado.${NC}"
else
  # Si no crea virtualhost, de todas forman habilitar headers en apache por si acaso
  a2enmod headers &>/dev/null || true
  systemctl restart apache2 &>/dev/null || systemctl reload apache2 &>/dev/null || true
fi

echo -e "\n${GREEN}====================================================================="
echo "                 ¡INSTALACIÓN COMPLETADA CON ÉXITO!                  "
echo "====================================================================="
echo -e "${NC}"
echo -e "Detalles de la instalación:"
echo -e "  📁 Panel Web:    ${YELLOW}$WEB_PATH${NC}"
echo -e "  🕒 Limpieza:      ${YELLOW}Automática de descargas cada 6 horas (Cron activo)${NC}"

if [ -n "$WEB_PASSWORD" ]; then
  echo -e "  🔐 Seguridad:     ${RED}Contraseña Web Activada${NC}"
else
  echo -e "  🔐 Seguridad:     ${GREEN}Acceso Público (Sin contraseña)${NC}"
fi

echo -e "\nPara verificar que todo funciona, abre en tu navegador el dominio o IP configurado."
echo -e "¡Gracias por usar YTB Downloader!"
echo -e "${GREEN}=====================================================================${NC}\n"
