# Bootcademy production Nginx

Copy `bootcademy.conf` to `/etc/nginx/sites-available/bootcademy` and
`bootcademy-laravel.conf` to `/etc/nginx/snippets/bootcademy-laravel.conf`.
The enabled-site symlink is `/etc/nginx/sites-enabled/bootcademy`.

The wildcard virtual host sends conventional favicon and Apple touch icon requests
to Laravel, which selects the logo for the requested academy. The shared Laravel
snippet contains the FastCGI buffer settings used by PHP-FPM.

Back up the live files before replacing them. Check the resulting configuration
with `sudo nginx -t`, then apply it with `sudo systemctl reload nginx`.
