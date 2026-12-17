@echo off
cd /d "%~dp0"
node preview\build.mjs
if errorlevel 1 exit /b 1
echo Abre http://127.0.0.1:8886/ en tu navegador.
echo Esta es la vista previa de interfaz. WordPress se inicia por separado.
node scripts\preview.mjs
