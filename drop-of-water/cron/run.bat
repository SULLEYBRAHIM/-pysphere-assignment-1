@echo off
rem Called by Windows Task Scheduler. Change the PHP path if XAMPP is not in C:\xampp.
set PHP=C:\xampp\php\php.exe
"%PHP%" "%~dp0run.php" >> "%~dp0..\storage\logs\cron.log" 2>&1
