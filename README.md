# YTB Downloader

YTB Downloader es una herramienta web privada/simple para descargar contenido de YouTube a disco local usando `yt-dlp` y `ffmpeg`. Esta instalacion esta publicada en:

`https://ytb.lobosolitario.tk/`

La aplicacion esta pensada para uso personal y contenido propio o con permiso.

## Ubicacion actual

```text
/var/www/html/ytb/
├── index.php          # Aplicacion principal
├── downloads/         # Archivos generados para descarga publica temporal
│   └── .htaccess      # Headers/MIME para MP4/MP3 e IDM/XDM
└── jobs/              # Archivos temporales de progreso mientras descarga
```

## Funciones principales

- Descarga videos de YouTube en MP4.
- Extrae audio en MP3.
- Muestra progreso de descarga en vivo.
- Muestra velocidad, ETA, etapa del proceso y porcentaje.
- Soporta enlaces directos compatibles con IDM/Xtreme Download Manager.
- Ordena los archivos descargados por fecha, el mas reciente arriba.
- Oculta archivos internos como `.htaccess`.
- Borra automaticamente archivos descargados despues de 6 horas.
- No requiere login en la configuracion actual.

## Calidades disponibles

Video MP4:

- 360p
- 480p
- 720p
- 1080p

Audio MP3:

- 128 kbps
- 192 kbps
- 320 kbps

Nota: la calidad final depende de lo que YouTube ofrezca para cada video. Si un video no tiene 1080p disponible, `yt-dlp` elegira la mejor opcion disponible segun el perfil solicitado.

## Requisitos del servidor

Sistema recomendado:

- Linux Debian/Ubuntu/Zorin o similar.
- Apache 2.4 con PHP habilitado.
- PHP 8.x.
- `yt-dlp`.
- `ffmpeg`.
- Cron habilitado.
- Modulo Apache `headers` habilitado.

Paquetes recomendados en Debian/Ubuntu:

```bash
sudo apt update
sudo apt install -y apache2 php libapache2-mod-php yt-dlp ffmpeg
sudo a2enmod headers
sudo systemctl restart apache2
```

Si `yt-dlp` del repositorio esta viejo, instalar o actualizar desde su fuente oficial o usando pipx. En esta instalacion actual se detecto:

```text
yt-dlp: /usr/local/bin/yt-dlp
ffmpeg: /usr/bin/ffmpeg
```

## Configuracion Apache

Ejemplo de virtualhost para un dominio o subdominio:

```apache
<VirtualHost *:80>
    ServerName ytb.example.com
    DocumentRoot /var/www/html/ytb

    <Directory /var/www/html/ytb>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>

    ErrorLog ${APACHE_LOG_DIR}/ytb-error.log
    CustomLog ${APACHE_LOG_DIR}/ytb-access.log combined
</VirtualHost>
```

Activar:

```bash
sudo a2ensite ytb-example.conf
sudo apache2ctl configtest
sudo systemctl reload apache2
```

## Configuracion para Cloudflare Tunnel

Si el servidor esta detras de CGNAT o no tiene IP publica, puede publicarse con Cloudflare Tunnel.

Public Hostname recomendado:

```text
ytb.tudominio.com -> http://localhost:80
```

En esta instalacion:

```text
ytb.lobosolitario.tk -> http://localhost:80
```

El tunnel apunta a `localhost`, por lo que no depende de la IP LAN de la PC.

## Compatibilidad IDM / Xtreme Download Manager

Los archivos generados se sirven como archivos estaticos bajo:

```text
/downloads/<archivo.mp4>
/downloads/<archivo.mp3>
```

Esto permite que IDM/XDM capturen el enlace y usen reanudacion de descarga.

La configuracion en `downloads/.htaccess` define:

```apache
Options -Indexes
AddType video/mp4 .mp4
AddType audio/mpeg .mp3
Header set Cache-Control "no-cache, no-store, must-revalidate"
Header set X-Content-Type-Options "nosniff"
```

Apache entrega soporte de rangos:

```text
Accept-Ranges: bytes
HTTP/1.1 206 Partial Content
```

Eso permite pausar y reanudar descargas en gestores compatibles.

## Limpieza automatica de archivos

Los archivos descargados se eliminan automaticamente despues de 6 horas.

Hay dos mecanismos:

1. Limpieza dentro de `index.php` cada vez que se carga la pagina.
2. Cron del sistema:

```text
/etc/cron.d/ytb-cleanup
```

Contenido actual:

```cron
17 * * * * www-data find /var/www/html/ytb/downloads -type f -mmin +360 -delete
```

Esto borra archivos con mas de 360 minutos, equivalente a 6 horas.

## Instalación Automática (Recomendado)

El proyecto cuenta con un script de instalación interactivo (`install.sh`) que automatiza todo el proceso: instalación de dependencias, descarga del motor `yt-dlp` actualizado, configuración de permisos, seguridad web y tareas Cron de limpieza.

Para instalar automáticamente en cualquier PC con Linux (Debian/Ubuntu/Zorin o compatible):

1. Abre una terminal y ve al directorio donde tienes los archivos descargados:
   ```bash
   cd ytb
   ```
2. Dale permisos de ejecución al instalador (si no los tiene):
   ```bash
   chmod +x install.sh
   ```
3. Ejecuta el script con privilegios de administrador:
   ```bash
   sudo ./install.sh
   ```
4. Responde a las breves preguntas en la pantalla:
   * **Ruta web:** Dónde se ubicarán los archivos públicos (por defecto `/var/www/html/ytb`).
   * **Seguridad:** Elige si quieres proteger la web con contraseña o dejarla pública.
   * **VirtualHost:** Decide si quieres que cree la plantilla de Apache para tu subdominio o IP local de forma automática.

Al finalizar, el script habrá dejado todo configurado, activado el cron y reiniciado el servidor web.

## Migración Manual (Alternativa)

Para mover la herramienta a otra PC de forma totalmente manual:

1. Instalar requisitos:

```bash
sudo apt update
sudo apt install -y apache2 php libapache2-mod-php yt-dlp ffmpeg
sudo a2enmod headers
sudo systemctl restart apache2
```

2. Copiar la carpeta completa:

```bash
sudo cp -a ytb /var/www/html/ytb
```

3. Ajustar permisos:

```bash
sudo chown -R www-data:www-data /var/www/html/ytb
sudo find /var/www/html/ytb -type d -exec chmod 775 {} \;
sudo find /var/www/html/ytb -type f -exec chmod 664 {} \;
```

4. Crear carpetas si no existen:

```bash
sudo mkdir -p /var/www/html/ytb/downloads /var/www/html/ytb/jobs
sudo chown -R www-data:www-data /var/www/html/ytb/downloads /var/www/html/ytb/jobs
```

5. Crear el virtualhost Apache para el nuevo dominio.

6. Si se usa Cloudflare Tunnel, agregar Public Hostname:

```text
tu-subdominio.tudominio.com -> http://localhost:80
```

7. Crear cron de limpieza:

```bash
sudo tee /etc/cron.d/ytb-cleanup >/dev/null <<'CRON'
17 * * * * www-data find /var/www/html/ytb/downloads -type f -mmin +360 -delete
CRON
sudo chmod 644 /etc/cron.d/ytb-cleanup
```

8. Probar:

```bash
php -l /var/www/html/ytb/index.php
curl -I -H 'Host: tu-subdominio.tudominio.com' http://127.0.0.1/
```

## Archivos que no deben borrarse

No borrar:

- `/var/www/html/ytb/index.php`
- `/var/www/html/ytb/downloads/.htaccess`
- `/etc/cron.d/ytb-cleanup`

Se pueden borrar sin problema:

- Archivos viejos dentro de `/var/www/html/ytb/downloads/`
- Archivos temporales dentro de `/var/www/html/ytb/jobs/` si no hay descargas activas
- Respaldos tipo `index.php.bak.*` si existieran

## Comandos utiles

Ver estado Apache:

```bash
systemctl status apache2
```

Validar PHP:

```bash
php -l /var/www/html/ytb/index.php
```

Ver archivos descargados:

```bash
ls -lh /var/www/html/ytb/downloads
```

Ver espacio del disco:

```bash
df -h /var/www/html/ytb/downloads
```

Probar sitio local:

```bash
curl -I -H 'Host: ytb.lobosolitario.tk' http://127.0.0.1/
```

Probar archivo con soporte de reanudacion:

```bash
curl -I http://127.0.0.1/downloads/archivo.mp4
curl -H 'Range: bytes=0-1023' -I http://127.0.0.1/downloads/archivo.mp4
```

## Seguridad y notas de uso

- La configuracion actual no pide password.
- Cualquier persona con acceso al subdominio puede iniciar descargas.
- Se recomienda mantenerlo en un dominio privado o protegido si se comparte fuera de casa.
- La app valida que la URL sea de YouTube o youtu.be.
- Los perfiles de descarga estan cerrados para evitar parametros arbitrarios.
- No se guardan logs permanentes; solo temporales durante la descarga.

## Estado actual de esta instalacion

- Dominio: `ytb.lobosolitario.tk`
- DocumentRoot: `/var/www/html/ytb`
- Limpieza: 6 horas
- Login: desactivado
- IDM/XDM: compatible con enlaces estaticos y `Accept-Ranges`

## Acciones masivas

La lista de archivos permite seleccionar elementos con checkbox.

Acciones disponibles:

- Descargar seleccionados: si es un archivo, redirige al enlace directo; si son varios, crea un ZIP temporal en `downloads/`.
- Eliminar seleccionados: borra del disco los archivos marcados.

La seleccion masiva usa validacion CSRF y solo acepta archivos existentes dentro de `/var/www/html/ytb/downloads`. No procesa rutas externas ni archivos ocultos.


