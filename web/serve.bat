@echo off
rem Starts the DoctorAround dev server at http://127.0.0.1:8000 using the PHP 8.3 that Laravel 12 needs.
rem Works from any terminal (or by double-clicking) without PHP being on the PATH.
rem Start MySQL in Laragon first.
rem
rem This runs PHP's built-in web server directly instead of "php artisan serve": artisan serve starts PHP through a
rem child process, which fails on this machine ("proc_open(): CreateProcess failed, error code: 2").
set "PATH=C:\laragon\bin\php\php-8.3.36-Win32-vs16-x64;C:\laragon\bin\composer;%PATH%"
cd /d "%~dp0"
echo DoctorAround running at http://127.0.0.1:8000  (Ctrl+C to stop)
rem opcache keeps compiled Laravel in memory: about 0.1 s per request instead of about 1 s (the built-in server handles one request at a time, so speed is what keeps the app from timing out).
php -d zend_extension=opcache -d opcache.enable=1 -d opcache.enable_cli=1 -d opcache.memory_consumption=192 -d opcache.validate_timestamps=1 -d opcache.revalidate_freq=2 -d opcache.jit=0 -S 127.0.0.1:8000 -t public
