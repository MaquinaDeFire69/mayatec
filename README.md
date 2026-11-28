# Chaac-Net & Vial-Safe

Plataforma de software para Chetumal, Quintana Roo, que reúne reportes ciudadanos de baches, desfondes, alcantarillas sin tapa e inundaciones, los muestra en un mapa con semáforo por zona y avisa a las personas suscritas por colonia o por punto con radio.

El proyecto tiene dos partes:

- **Web y API:** Laravel (este repositorio).
- **App móvil:** Flutter (en desarrollo).

> Estado: versión de demostración. El envío real de alertas por WhatsApp, la clasificación de severidad con IA y las rutas seguras todavía no están conectados (ver [Pendiente](#pendiente)).

## Qué incluye hoy

| Ruta web | Función |
|---|---|
| `/` | Mapa «Modo Tormenta» con reportes aprobados, filtros y estado por zona |
| `/reportar` | Reportar un problema con foto y ubicación |
| `/alertas` | Activar alertas por colonia o por punto en el mapa con radio de 300 m, 500 m o 1 km |
| `/panel` | Panel de cliente con resumen y estado por zona |
| `/autoridades` | Lista de reportes, aprobar o rechazar y exportar a CSV |

Además, una API en `/api` (autenticación con Laravel Sanctum) que usarán la web y la app móvil.

## Requisitos

- PHP 8.3 o más reciente, con las extensiones `pgsql`, `pdo_pgsql`, `gd`, `mbstring`, `fileinfo` y `zip`
- Composer
- Node.js (versión LTS) y npm
- PostgreSQL con la extensión **PostGIS**
- Git
- Para la app móvil: Flutter (canal estable) y Android Studio

## Instalación de la web y la API

### 1. Clonar e instalar dependencias

```bash
git clone https://github.com/TU_USUARIO/TU_REPO.git
cd TU_REPO
composer install
npm install
npm run build
```

### 2. Configurar el entorno

```bash
cp .env.example .env        # En Windows: copy .env.example .env
php artisan key:generate
```

Edita `.env` con los datos de tu PostgreSQL:

```env
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=chaacnet
DB_USERNAME=postgres
DB_PASSWORD=tu_contraseña

QUEUE_CONNECTION=database
MAIL_MAILER=log
FILESYSTEM_DISK=public
```

### 3. Preparar la base de datos

Crea la base y activa PostGIS (una sola vez):

```sql
CREATE DATABASE chaacnet;
\c chaacnet
CREATE EXTENSION postgis;
```

Para instalar PostGIS en Windows, abre **Stack Builder** (viene con el instalador de PostgreSQL) y elige PostGIS en *Spatial Extensions*. En Mac: `brew install postgis`.

### 4. Migrar y cargar datos de prueba

```bash
php artisan migrate
php artisan db:seed
php artisan storage:link
```

Las migraciones de roles (Spatie) y de fotos (media library) ya vienen incluidas en `database/migrations/`; no hace falta publicarlas otra vez.

### 5. Levantar el proyecto

Abre dos terminales:

```bash
php artisan serve --host=0.0.0.0
php artisan queue:work
```

La segunda es necesaria: clasifica cada reporte nuevo en segundo plano.

Abre `http://localhost:8000`.

El panel de administración de Filament está en `/admin`. Para crear un usuario de ese panel: `php artisan make:filament-user`.

## Usuarios de demostración

El seeder crea estos usuarios, todos con la contraseña `password`:

| Correo | Rol | Sirve para |
|---|---|---|
| `ciudadano@chaacnet.test` | ciudadano | Reportar y activar alertas |
| `validador@chaacnet.test` | validador | Aprobar y rechazar en `/autoridades` |
| `admin@chaacnet.test` | administrador | Todo lo anterior |

También crea 4 zonas con coordenadas **aproximadas** (Centro, Barrio Bravo, Proterritorio y Solidaridad), 15 reportes de ejemplo y un cliente B2B con el plan Básico.

> **Importante:** son datos solo para pruebas locales. Antes de publicar el sistema real, no ejecutes el seeder de demostración (`DemoDataSeeder`), cambia las contraseñas y corrige las coordenadas de las zonas.

## Probar la API desde la terminal

En Windows PowerShell, `curl` es otro comando; usa `Invoke-RestMethod` o `curl.exe`.

```powershell
# Iniciar sesión y guardar el token
$r = Invoke-RestMethod -Method Post -Uri http://localhost:8000/api/login -Headers @{Accept="application/json"} -ContentType "application/json" -Body '{"email":"ciudadano@chaacnet.test","password":"password"}'
$token = $r.token

# Enviar un reporte con foto
curl.exe -X POST http://localhost:8000/api/reports -H "Authorization: Bearer $token" -H "Accept: application/json" -F "type=desfonde" -F "lat=18.5075" -F "lng=-88.2970" -F "photo=@C:\ruta\foto.jpg" -F "comment=Hundimiento"

# Ver el mapa y el semáforo
Invoke-RestMethod http://localhost:8000/api/reports
Invoke-RestMethod http://localhost:8000/api/zones/status
```

| Método | Ruta | Acceso |
|---|---|---|
| POST | `/api/register`, `/api/login` | Público |
| GET | `/api/reports`, `/api/zones`, `/api/zones/status` | Público |
| POST | `/api/reports` | Con sesión |
| PATCH | `/api/reports/{id}/review` | Validador o administrador |
| GET, POST, DELETE | `/api/subscriptions` | Con sesión |
| GET | `/api/panel/summary` | Con sesión |
| GET | `/api/admin/reports` | Validador, administrador o autoridad |

## App móvil (Flutter)

```bash
cd app            # o la carpeta donde esté el proyecto Flutter
flutter pub get
flutter run
```

Para que el emulador de Android llegue a la API de tu computadora, usa esta dirección base: `http://10.0.2.2:8000/api`. Con un celular físico, usa la IP de tu computadora en la misma red wifi y levanta Laravel con `--host=0.0.0.0`.

Mientras pruebes sin HTTPS, agrega `android:usesCleartextTraffic="true"` en la etiqueta `<application>` de `android/app/src/main/AndroidManifest.xml`.

## Problemas comunes

| Síntoma | Causa y solución |
|---|---|
| Error 500 al iniciar sesión, «no existe la relación roles» | Faltan migraciones. Ejecuta `php artisan migrate`. |
| Error al activar PostGIS | Tu usuario de PostgreSQL no puede crear extensiones. Ejecuta `CREATE EXTENSION postgis;` como superusuario. |
| Error 500 al subir una foto | PHP no tiene la extensión `gd`. En XAMPP, quita el `;` de `extension=gd` en `php.ini` y reinicia. |
| Las fotos no se ven | Ejecuta `php artisan storage:link`. |
| Los reportes nuevos no se clasifican | Falta `php artisan queue:work` en otra terminal. |
| El panel de Filament sale sin estilos | Ejecuta `php artisan filament:assets`. |
| La web sale sin estilos | Ejecuta `npm install` y `npm run build`. |
| Los mapas salen en blanco | Revisa tu conexión: Leaflet y OpenStreetMap se cargan desde internet. |
| Cambios en rutas o vistas que no se ven | `php artisan optimize:clear` |

## Pendiente

- Envío real de alertas por WhatsApp al aprobar un reporte (WhatsApp Business Cloud API).
- Clasificación de severidad con visión artificial. Hoy es simulada según el tipo de reporte (`app/Jobs/ClassifyReportSeverity.php`).
- Rutas seguras que eviten los puntos rojos.
- Ligar a los usuarios del panel de cliente con su organización y plan.
- Sesión con cookies en la web (hoy el token se guarda en el navegador).
- Cargar las zonas reales con sus límites.

## Estructura principal

```
app/Http/Controllers/Api/   Controladores de la API
app/Models/                 Modelos (Report, Zone, AlertSubscription, ...)
app/Jobs/                   Clasificación de reportes en segundo plano
app/Services/               Asignación de zona por ubicación
database/migrations/        Esquema PostgreSQL + PostGIS
database/seeders/           Roles, zonas y datos de prueba
resources/views/            Vistas web (Blade + Leaflet)
routes/api.php, web.php     Rutas
```

## Seguridad y datos personales

Los reportes incluyen fotos y ubicación, que son datos personales. Antes de operar con usuarios reales, publica un aviso de privacidad y no subas nunca al repositorio el archivo `.env`.
