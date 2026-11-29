@echo off
rem Same as serve.bat, but reachable from a phone on the same Wi-Fi (listens on all network interfaces).
rem The phone app talks to http://<this PC's IP>:8000. Windows may ask to allow php.exe through the firewall: allow it
rem for private networks. Only use this on a network you trust: it exposes the dev server and its dev accounts.
set "PATH=C:\laragon\bin\php\php-8.3.36-Win32-vs16-x64;C:\laragon\bin\composer;%PATH%"
cd /d "%~dp0"
echo Doctor Around running for the local network on port 8000  (Ctrl+C to stop)
rem opcache keeps compiled Laravel in memory: about 0.1 s per request instead of about 1 s (the built-in server handles one request at a time, so speed is what keeps the app from timing out).
php -d zend_extension=opcache -d opcache.enable=1 -d opcache.enable_cli=1 -d opcache.memory_consumption=192 -d opcache.validate_timestamps=1 -d opcache.revalidate_freq=2 -d opcache.jit=0 -S 0.0.0.0:8000 -t public
