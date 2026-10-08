@echo off
cd /d "%~dp0"
if exist run.log del /q run.log
start "wagateway-node" /min cmd /c "node index.js > run.log 2>&1"
echo Started WA-Gateway Node.js. Log: %~dp0run.log
echo Health: http://localhost:3000/health