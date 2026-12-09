# Corre /avanza en sesiones NUEVAS de Claude Code (1 fase por sesion = contexto corto, plan Pro).
# Uso (en la carpeta del proyecto):  powershell -ExecutionPolicy Bypass -File scripts\avanza-loop.ps1 -Fases 3 [-Pedido "Jarvis"]
# Para: cuando no quedan fases pendientes, cuando 2 fases seguidas terminan no_verificado/pausado, si Claude falla (limite) o al llegar a -Fases.
# Usa tu suscripcion de Claude (sin API). No hace push/merge/deploy (lo prohiben la skill y tus permisos).
param([int]$Fases = 3, [string]$Pedido = "", [string]$Modelo = "sonnet")
$ErrorActionPreference = "Stop"
$claude = Join-Path $env:APPDATA "npm\claude.cmd"
if (-not (Test-Path $claude)) { $claude = "claude" }
$estado = "docs\prompts\ESTADO.md"; $plan = "docs\prompts\plan-fases.md"
$logs = "docs\prompts\logs"; New-Item -ItemType Directory -Force $logs | Out-Null
$bloq = 0
for ($i = 1; $i -le $Fases; $i++) {
  if ((Test-Path $plan) -and -not (Select-String -Path $plan -Pattern '\|\s*(pendiente|en-curso)\s*\|' -Quiet)) { Write-Host "Sin fases pendientes. Fin."; break }
  $ts = Get-Date -Format "yyyyMMdd-HHmm"
  $prompt = "/avanza $Pedido. Modo autonomo: no preguntes; decide y anota en DECISIONES.md; lo urgente a PREGUNTAS.md y sigue. Cierra la fase con el paso 8."
  $tmp = Join-Path $env:TEMP "avanza-prompt.txt"; Set-Content -Path $tmp -Value $prompt -Encoding UTF8
  Write-Host "[$i/$Fases] $ts sesion nueva..."
  Get-Content $tmp -Raw | & $claude -p --model $Modelo --permission-mode acceptEdits *> "$logs\avanza-$ts.log"
  if ($LASTEXITCODE -ne 0) { Write-Host "Claude salio con error ($LASTEXITCODE): limite de uso o fallo. Ver $logs\avanza-$ts.log"; break }
  $e = if (Test-Path $estado) { Get-Content $estado -Raw } else { "" }
  $m = [regex]::Matches($e, 'estado (\w+)')
  $ult = if ($m.Count) { $m[$m.Count-1].Groups[1].Value } else { "" }
  if ($ult -in @("no_verificado","pausado")) { $bloq++ } else { $bloq = 0 }
  if ($bloq -ge 2) { Write-Host "2 fases bloqueadas seguidas. Revisa ESTADO.md y PREGUNTAS.md."; break }
}
Write-Host "Resumen en $estado"
