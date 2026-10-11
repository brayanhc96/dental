<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework. You can also check out [Laravel Learn](https://laravel.com/learn), where you will be guided through building a modern Laravel application.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com)**
- **[Tighten Co.](https://tighten.co)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Redberry](https://redberry.international/laravel-development)**
- **[Active Logic](https://activelogic.com)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).

---

## Clínica dental: arranque local y seeders de demo

Requisitos: PHP 8.3, Composer, Node, MySQL (Laragon). Copiar `.env.example` a `.env` y configurar `DB_*`.

```bash
composer install
php artisan key:generate
php artisan migrate
php artisan clinic:ensure-demo-admin   # si users=0 (también auto tras migrate en local)
npm install && npm run build
php artisan serve
```

**Login imposible con «credenciales incorrectas» y admin demo:** suele ser `users` vacío tras `migrate` sin seed. Ver [`docs/operaciones/BASE-DATOS-LOCAL.md`](docs/operaciones/BASE-DATOS-LOCAL.md) (no usar `migrate:fresh` / `db:wipe` sin necesidad).

Datos de demo (orden recomendado; `ClinicScheduleSeeder` reemplaza los horarios de la clínica 1 al volver a ejecutarse; no se ha verificado la reejecución de los demás):

| Orden | Comando | Qué carga |
|-------|---------|-----------|
| 1 | `php artisan db:seed --class=RolesAndPermissionsSeeder` | 4 roles, permisos y usuario admin `admin@consultorio.test` / `password` (solo demo) |
| 2 | `php artisan db:seed --class=Permissions\\CashPermissionsSeeder` | Permiso de caja (`payments.view`) |
| 3 | `php artisan db:seed --class=ClinicScheduleSeeder` | Horario L–V + Sábado, 2 sillones (rooms) y horarios por profesional |
| 4 | `php artisan db:seed --class=HolidaysSeeder` | Feriados Perú 2026–2027 como excepciones de horario (requiere el admin del paso 1) |
| 5 | `php artisan db:seed --class=ServiceCatalogSeeder` | Categorías, servicios y 4 precios de demo (COP) |
| 6 | `php artisan db:seed --class=CatalogoMinsaSeeder` | Catálogo de hallazgos odontológicos MINSA (`database/data/minsa_hallazgos.json`, 38 NTS + `extraccion_indicada`) |

Opcional: `php artisan db:seed --class=Cie10Seeder` carga el subconjunto dental de CIE-10 (`database/data/cie10.json`); el archivo oficial se importa con `php artisan cie10:import {json}`.

`php artisan migrate --seed` ejecuta solo `DatabaseSeeder` (roles, permisos y un usuario de prueba); para la demo completa usa los comandos de la tabla en el orden indicado.

Tests: `php artisan test` (BD `clinica_dental_test`) y calidad: `vendor/bin/pint` y `vendor/bin/phpstan analyse`.

Backups y restore: ver [`docs/hosting-verpex.md`](docs/hosting-verpex.md) § Backups y `scripts/backup-mysql.example.sh` / `scripts/backup-files.example.sh`.
