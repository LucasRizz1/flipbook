@echo off
rem ---------------------------------------------------------------------------
rem  Converte um PDF do catalogo para o flipbook e gera o .zip do WordPress.
rem  Uso: arraste o PDF para este arquivo (ou: "Converter catalogo.cmd" arquivo.pdf pt)
rem  Na primeira vez ele prepara o Python com PyMuPDF e Pillow (precisa de internet).
rem ---------------------------------------------------------------------------
setlocal
chcp 65001 >nul
if "%~1"=="" (
  echo Arraste o PDF do catalogo para este arquivo.
  pause
  exit /b 1
)
set "VENV=%LOCALAPPDATA%\catalogo-digital\venv"
if not exist "%VENV%\Scripts\python.exe" (
  echo Preparando o conversor ^(so na primeira vez^)...
  python -m venv "%VENV%" || goto erro
  "%VENV%\Scripts\python.exe" -m pip install --disable-pip-version-check -q pymupdf pillow || goto erro
)
"%VENV%\Scripts\python.exe" "%~dp0tools\converter_dheytecnica.py" %*
if errorlevel 1 goto erro
echo.
pause
exit /b 0

:erro
echo.
echo Algo deu errado (veja a mensagem acima). E preciso ter o Python 3 instalado.
pause
exit /b 1
