<?php
date_default_timezone_set('America/Mexico_City');
session_start();
$subpath = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
$base = __DIR__;
$downloads = $base . "/downloads";
$jobs = $base . "/jobs";
$pass = "";
$_SESSION["auth"] = true; // public ytb
if (!is_dir($downloads)) mkdir($downloads, 0775, true);
if (!is_dir($jobs)) mkdir($jobs, 0775, true);

function h($v){ return htmlspecialchars((string)$v, ENT_QUOTES, "UTF-8"); }
function csrf(){ return "ytb-no-expire"; }
function fmt($bytes){ $u=["B","KB","MB","GB","TB"]; $i=0; $bytes=(float)$bytes; while($bytes>=1024 && $i<count($u)-1){$bytes/=1024;$i++;} return ($i?number_format($bytes,1):number_format($bytes,0))." ".$u[$i]; }
function ok_url($url){
    $p = parse_url($url);
    if (!$p || empty($p["host"]) || empty($p["scheme"])) return false;
    if (!in_array(strtolower($p["scheme"]), ["http", "https"], true)) return false;
    $host = strtolower($p["host"]);
    return $host === "youtu.be" || $host === "youtube.com" || str_ends_with($host, ".youtube.com");
}

function cleanup_old_downloads($downloads){
    $maxAge = 6 * 60 * 60;
    foreach (scandir($downloads) ?: [] as $f) {
        if ($f === "." || $f === "..") continue;
        $path = $downloads . "/" . $f;
        if (is_file($path) && time() - filemtime($path) > $maxAge) @unlink($path);
    }
}
cleanup_old_downloads($downloads);
function cleanup_old_jobs($jobs){
    foreach (scandir($jobs) ?: [] as $f) {
        if ($f === "." || $f === "..") continue;
        $path = $jobs . "/" . $f;
        if (is_file($path) && time() - filemtime($path) > 3600) @unlink($path);
    }
}
cleanup_old_jobs($jobs);
function clean_job($job){ return preg_match('/^[0-9]{14}-[a-f0-9]{6}$/', (string)$job) ? (string)$job : ''; }
function job_state($jobs, $job){
    $job = clean_job($job);
    if ($job === '') return ["ok"=>false,"message"=>"Trabajo invalido"];
    $logFile = $jobs . "/" . $job . ".log";
    $pidFile = $jobs . "/" . $job . ".pid";
    $exists = is_file($logFile) || is_file($pidFile);
    $log = is_file($logFile) ? (file_get_contents($logFile) ?: '') : '';
    $pid = is_file($pidFile) ? (int)trim(file_get_contents($pidFile)) : 0;
    $running = $pid > 0 && is_dir("/proc/" . $pid);
    $percent = 0.0; $speed = ''; $eta = ''; $message = ''; $hidePanel = false; $stage = $running ? 'Preparando...' : ($exists ? 'Finalizado' : 'Trabajo no encontrado');
    foreach (preg_split('/\r?\n/', $log) as $line) {
        if (preg_match('/\[download\]\s+([0-9.]+)%/', $line, $m)) $percent = max($percent, (float)$m[1]);
        if (preg_match('/\[download\].*?\bat\s+([^\s]+\/s)/', $line, $m)) $speed = $m[1];
        if (preg_match('/\[download\].*?\bETA\s+([^\s]+)/', $line, $m)) $eta = $m[1];
        if (stripos($line, '[ExtractAudio]') !== false) { $stage = 'Convirtiendo a MP3...'; $percent = max($percent, 96); }
        if (stripos($line, '[Merger]') !== false) { $stage = 'Fusionando audio y video...'; $percent = max($percent, 96); }
        if (stripos($line, 'Deleting original file') !== false || stripos($line, 'has already been downloaded') !== false) $percent = 100;
    }
    if ($percent > 0 && $percent < 96) $stage = 'Descargando...';
    if (!$running && $log !== '' && stripos($log, 'ERROR:') === false) $percent = max($percent, 100);
    if (stripos($log, 'Premieres in') !== false) {
        $stage = 'Error';
        $hidePanel = true;
        if (preg_match('/Premieres in\s+([^\r\n]+)/i', $log, $m)) {
            $premiereDelay = trim($m[1]);
            $premiereDelay = str_ireplace(['days','day','hours','hour','minutes','minute'], ['dias','dia','horas','hora','minutos','minuto'], $premiereDelay);
            $message = 'El video aún no se publica. Premiere programada en ' . $premiereDelay . '.';
        } else {
            $message = 'El video aún no se publica. YouTube indica que es una premiere programada.';
        }
    }
    elseif (stripos($log, 'ERROR:') !== false) { $stage = 'Error'; $message = 'No se pudo descargar el video. Revisa el log del trabajo.'; }
    return [
        "ok"=>true,
        "job"=>$job,
        "running"=>$running,
        "percent"=>round(min(100, $percent), 1),
        "speed"=>$speed,
        "eta"=>$eta,
        "stage"=>$stage,
        "message"=>$message,
        "hide_panel"=>$hidePanel,
        "log"=>$hidePanel ? "" : trim(substr($log, -6000)),
    ];
}

if (isset($_GET["logout"])) { header("Location: /"); exit; }

if (isset($_GET["ajax_log"])) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(job_state($jobs, $_GET["ajax_log"]));
    exit;
}

$msg = ""; $bad = false;
if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "login") {
    if (hash_equals($pass, (string)($_POST["password"] ?? ""))) { $_SESSION["auth"] = true; header("Location: /"); exit; }
    $msg = "Password incorrecto"; $bad = true;
}

if (empty($_SESSION["auth"])) {
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>YTB Downloader</title><link rel="icon" type="image/svg+xml" href="<?=h($subpath)?>/favicon.svg"><style>
body{margin:0;min-height:100vh;display:grid;place-items:center;background:#070b12;color:#e5e7eb;font-family:Inter,system-ui,Segoe UI,Arial}.box{width:min(380px,92vw);background:#0f172a;border:1px solid #253044;border-radius:16px;padding:22px;box-shadow:0 25px 80px #0009}.logo{width:48px;height:48px;border-radius:14px;background:#ef4444;display:grid;place-items:center;font-weight:900;margin-bottom:12px}h1{font-size:21px;margin:0 0 6px}.muted{color:#94a3b8;font-size:13px;margin-bottom:16px}input,button{width:100%;border-radius:10px;padding:11px;font:inherit}input{background:#080d18;color:#fff;border:1px solid #253044}button{margin-top:10px;background:#38bdf8;border:0;color:#06111d;font-weight:800;cursor:pointer}.bad{background:#3a1218;border:1px solid #7f1d1d;color:#fecdd3;padding:10px;border-radius:10px;margin-bottom:12px}</style></head><body><form class="box" method="post"><div class="logo">YTB</div><h1>YTB Downloader</h1><div class="muted">Acceso privado</div><?php if($msg):?><div class="bad"><?=h($msg)?></div><?php endif;?><input type="hidden" name="action" value="login"><input type="password" name="password" placeholder="Password" autofocus><button>Entrar</button></form><footer class="ytb-footer" style="margin:18px auto 0;max-width:1120px;padding:14px 18px;color:#94a3b8;font-size:12px;line-height:1.7;text-align:center;border-top:1px solid rgba(148,163,184,.18)"><div style="color:#38bdf8">Developer: Bywarrior</div><div style="color:#a78bfa">Code: Codex IA</div><div style="color:#fb7185">Server: El Tibor Guerrero Mexico</div></footer></body></html><?php exit; }

if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "bulk") {
    if (false) { $msg=""; $bad=false; }
    else {
        $bulkAction = (string)($_POST["bulk_action"] ?? "");
        $selected = $_POST["files"] ?? [];
        if (!is_array($selected)) $selected = [];
        $safeFiles = [];
        foreach ($selected as $f) {
            $f = basename((string)$f);
            if ($f === "" || $f[0] === ".") continue;
            $path = $downloads . "/" . $f;
            if (is_file($path)) $safeFiles[$f] = $path;
        }
        if (!$safeFiles) { $msg="Selecciona al menos un archivo"; $bad=true; }
        elseif ($bulkAction === "delete") {
            foreach ($safeFiles as $path) @unlink($path);
            $msg = count($safeFiles) . " archivo(s) eliminado(s)";
        } elseif ($bulkAction === "download") {
            if (count($safeFiles) === 1) {
                $only = array_key_first($safeFiles);
                header("Location: /downloads/" . rawurlencode($only));
                exit;
            }
            $zipName = "ytb-seleccion-" . date("Ymd-His") . ".zip";
            $zipPath = $downloads . "/" . $zipName;
            $cmd = "cd " . escapeshellarg($downloads) . " && zip -q -j " . escapeshellarg($zipPath);
            foreach (array_keys($safeFiles) as $f) $cmd .= " " . escapeshellarg($f);
            shell_exec($cmd);
            if (is_file($zipPath)) {
                header("Location: /downloads/" . rawurlencode($zipName));
                exit;
            }
            $msg="No se pudo crear el ZIP"; $bad=true;
        } else { $msg="Accion no valida"; $bad=true; }
    }
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "download") {
    if (false) { $msg=""; $bad=false; }
    else {
        $url = trim((string)($_POST["url"] ?? ""));
        if (!ok_url($url)) { $msg="URL no valida. Usa YouTube o youtu.be."; $bad=true; }
        else {
            $id = date("YmdHis") . "-" . bin2hex(random_bytes(3));
            $log = $jobs . "/" . $id . ".log";
            $pidfile = $jobs . "/" . $id . ".pid";
            $mode = (string)($_POST["mode"] ?? "mp4_720");
            $profiles = [
                "mp4_360" => ["type"=>"mp4", "label"=>"MP4 360p", "height"=>360],
                "mp4_480" => ["type"=>"mp4", "label"=>"MP4 480p", "height"=>480],
                "mp4_720" => ["type"=>"mp4", "label"=>"MP4 720p", "height"=>720],
                "mp4_1080" => ["type"=>"mp4", "label"=>"MP4 1080p", "height"=>1080],
                "mp3_128" => ["type"=>"mp3", "label"=>"MP3 128 kbps", "quality"=>"128K"],
                "mp3_192" => ["type"=>"mp3", "label"=>"MP3 192 kbps", "quality"=>"192K"],
                "mp3_320" => ["type"=>"mp3", "label"=>"MP3 320 kbps", "quality"=>"320K"],
            ];
            if (!isset($profiles[$mode])) $mode = "mp4_720";
            $profile = $profiles[$mode];
            $yt = trim(shell_exec("command -v yt-dlp")) ?: "/usr/bin/yt-dlp";
            $out = $downloads . "/%(title).180B [%(id)s].%(ext)s";
            if ($profile["type"] === "mp3") {
                $cmd = "cd " . escapeshellarg($downloads) . " && " . escapeshellcmd($yt)
                    . " --no-playlist --newline --restrict-filenames -x --audio-format mp3 --audio-quality " . escapeshellarg($profile["quality"])
                    . " -o " . escapeshellarg($out) . " " . escapeshellarg($url)
                    . " > " . escapeshellarg($log) . " 2>&1 & echo $! > " . escapeshellarg($pidfile);
            } else {
                $height = (int)$profile["height"];
                $format = "bv*[height<=".$height."][ext=mp4]+ba[ext=m4a]/b[height<=".$height."][ext=mp4]/best[height<=".$height."]";
                $cmd = "cd " . escapeshellarg($downloads) . " && " . escapeshellcmd($yt)
                    . " --no-playlist --newline --restrict-filenames --merge-output-format mp4 -f " . escapeshellarg($format)
                    . " -o " . escapeshellarg($out) . " " . escapeshellarg($url)
                    . " > " . escapeshellarg($log) . " 2>&1 & echo $! > " . escapeshellarg($pidfile);
            }
            shell_exec($cmd);
            header("Location: /?job=" . rawurlencode($id));
            exit;
        }
    }
}

$activeJob = clean_job($_GET["job"] ?? '');
$activeState = $activeJob ? job_state($jobs, $activeJob) : null;
$files = array_values(array_filter(scandir($downloads) ?: [], fn($f)=>$f!=="." && $f!==".." && $f[0] !== "."));
usort($files, fn($a, $b) => (filemtime($downloads . "/" . $b) ?: 0) <=> (filemtime($downloads . "/" . $a) ?: 0));
$diskTotal = disk_total_space($downloads) ?: 0;
$diskFree = disk_free_space($downloads) ?: 0;
$diskUsed = max(0, $diskTotal - $diskFree);
$diskPct = $diskTotal ? round(($diskUsed / $diskTotal) * 100, 1) : 0;
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>YTB Downloader</title><link rel="icon" type="image/svg+xml" href="<?=h($subpath)?>/favicon.svg"><style>
:root{color-scheme:dark;--bg:#070b12;--panel:#0f172a;--line:#253044;--text:#e5e7eb;--muted:#94a3b8;--accent:#38bdf8;--ok:#22c55e;--bad:#fb7185}*{box-sizing:border-box}body{margin:0;background:linear-gradient(180deg,#111827,#070b12 300px);color:var(--text);font-family:Inter,system-ui,Segoe UI,Arial;font-size:14px}.wrap{max-width:1050px;margin:0 auto;padding:18px}.top{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:14px}.brand{display:flex;gap:12px;align-items:center}.logo{width:42px;height:42px;border-radius:13px;background:#ef4444;display:grid;place-items:center;font-weight:900}.brand h1{font-size:21px;margin:0}.muted{color:var(--muted);font-size:13px}.btn,button,input,select{font:inherit}.btn,button{border:1px solid var(--line);background:#0b1220;color:var(--text);border-radius:10px;padding:9px 12px;text-decoration:none;font-weight:750;cursor:pointer}.primary{background:var(--accent);border-color:var(--accent);color:#05111c}.grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}.card{background:rgba(15,23,42,.96);border:1px solid var(--line);border-radius:16px;padding:15px;box-shadow:0 20px 70px #0006}.card h2{font-size:14px;text-transform:uppercase;letter-spacing:.05em;color:var(--muted);margin:0 0 12px}.field{display:flex;gap:8px}.field input,.field select{flex:1;min-width:0;background:#080d18;color:var(--text);border:1px solid var(--line);border-radius:10px;padding:11px}.field select{flex:0 0 150px}.notice{position:fixed;top:16px;right:16px;z-index:9999;max-width:min(360px,calc(100vw - 32px));padding:11px 13px;border-radius:12px;margin:0;box-shadow:0 18px 45px #0008;animation:toastHide .25s ease 2.75s forwards}@keyframes toastHide{to{opacity:0;transform:translateY(-8px);pointer-events:none}}.ok{background:#052e1a;border:1px solid #166534;color:#86efac}.bad{background:#3a1218;border:1px solid #7f1d1d;color:#fecdd3}.list{display:grid;gap:8px}.item{display:flex;justify-content:space-between;align-items:center;gap:10px;border:1px solid var(--line);background:#0b1220;border-radius:12px;padding:10px;min-width:0}.name{min-width:0;flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.filelink{color:var(--text);text-decoration:none;display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:100%}.filelink:hover{color:var(--accent)}.size,.date{color:var(--muted);font-size:12px;white-space:nowrap}.date{margin-left:12px}.download-btn{margin-left:12px}.check{width:18px;height:18px;accent-color:var(--accent);flex:0 0 auto}.bulkbar{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin:0 0 10px}.bulkbar select{background:#080d18;color:var(--text);border:1px solid var(--line);border-radius:10px;padding:9px}.bulkbar .muted{margin-right:auto}.log{background:#050914;border:1px solid var(--line);border-radius:12px;padding:10px;max-height:260px;overflow:auto;font:12px ui-monospace,Consolas,monospace;color:#cbd5e1;white-space:pre-wrap}.hint{line-height:1.45;color:var(--muted);font-size:13px;margin-top:10px}.progress{height:12px;background:#0b1220;border:1px solid var(--line);border-radius:999px;overflow:hidden;margin:10px 0}.progress span{display:block;height:100%;width:0;background:linear-gradient(90deg,var(--accent),var(--ok));transition:width .25s}.disk-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:10px}.disk-stat{background:#0b1220;border:1px solid var(--line);border-radius:12px;padding:10px}.disk-stat b{display:block;font-size:18px;margin-top:3px}@media(max-width:760px){.disk-grid{grid-template-columns:1fr}}.progress-meta{display:flex;justify-content:space-between;gap:10px;color:var(--muted);font-size:13px}.job-title{display:flex;justify-content:space-between;gap:10px;align-items:center}.pct{font-size:28px;font-weight:900;color:#e0f2fe}@media(max-width:760px){.wrap{padding:11px}.grid{grid-template-columns:1fr}.top{align-items:stretch;flex-direction:column}.field{flex-direction:column}.field select{flex:auto}.item{align-items:flex-start;flex-direction:column}.btn,button{width:100%;text-align:center}.progress-meta{flex-direction:column}}</style></head><body><div class="wrap"><div class="top"><div class="brand"><div class="logo">YTB</div><div><h1>YTB Downloader</h1><div class="muted">MP4 360p-1080p o MP3 128-320 kbps</div></div></div></div><?php if($msg):?><div class="notice <?= $bad?"bad":"ok" ?>"><?=h($msg)?></div><?php endif;?>
<?php if($activeJob && $activeState): ?><section class="card" id="jobCard" style="margin-bottom:14px"><div class="job-title"><div><h2>Descarga en curso</h2><div class="muted">Trabajo <?=h($activeJob)?></div></div><div class="pct" id="pct"><?=h($activeState['percent'])?>%</div></div><div class="progress"><span id="bar" style="width:<?=h($activeState['percent'])?>%"></span></div><div class="progress-meta"><span id="stage"><?=h($activeState['stage'])?></span><span><b id="speed"><?=h($activeState['speed'] ?: '-')?></b> · ETA <b id="eta"><?=h($activeState['eta'] ?: '-')?></b></span></div><pre class="log" id="liveLog"><?=h($activeState['log'] ?: 'Esperando salida...')?></pre></section><?php endif; ?>
<div class="grid"><section class="card"><h2>Nueva descarga</h2><form method="post"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="download"><div class="field"><input name="url" placeholder="https://www.youtube.com/watch?v=..." required><select name="mode"><optgroup label="Video MP4"><option value="mp4_360">MP4 360p</option><option value="mp4_480">MP4 480p</option><option value="mp4_720" selected>MP4 720p</option><option value="mp4_1080">MP4 1080p</option></optgroup><optgroup label="Audio MP3"><option value="mp3_128">MP3 128 kbps</option><option value="mp3_192">MP3 192 kbps</option><option value="mp3_320">MP3 320 kbps</option></optgroup></select><button class="primary" style="background:linear-gradient(90deg,var(--accent),var(--ok))">Procesar</button></div></form><div class="hint">Uso privado: descarga solo contenido propio o con permiso.<div style="margin-top:8px">Este sitio convierte enlaces de YouTube en archivos MP4 o MP3 temporales para descargarlos desde el servidor.</div></div></section><section class="card"><h2>Almacenamiento</h2><div class="muted">/var/www/html/ytb/downloads</div><div class="disk-grid"><div class="disk-stat"><span class="muted">Usado</span><b><?=fmt($diskUsed)?></b></div><div class="disk-stat"><span class="muted">Disponible</span><b><?=fmt($diskFree)?></b></div><div class="disk-stat"><span class="muted">Total</span><b><?=fmt($diskTotal)?></b></div></div><div class="progress"><span style="width:<?=h($diskPct)?>%"></span></div><div class="hint"><?=h($diskPct)?>% usado. Los archivos se autoeliminan despues de 6 horas.</div></section><section class="card" style="grid-column:1/-1"><h2>Archivos descargados</h2><form method="post" id="bulkForm"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="bulk"><div class="bulkbar"><label class="muted"><input class="check" type="checkbox" id="checkAll" onchange="toggleAll(this)"> Seleccionar todo</label><select name="bulk_action" required><option value="">Accion masiva</option><option value="download">Descargar seleccionados</option><option value="delete">Eliminar seleccionados</option></select><button class="btn primary" type="submit">Aplicar</button></div><div class="list"><?php if(!$files):?><div class="muted">Sin archivos todavia.</div><?php endif; foreach($files as $f): if($f === "" || $f[0] === ".") continue; $path=$downloads."/".$f; if(!is_file($path)) continue; ?><?php $icon = strtolower(pathinfo($f, PATHINFO_EXTENSION)) === "mp3" ? "🎵" : "🎬"; ?><?php $href = "downloads/" . rawurlencode($f); ?><div class="item"><input class="check file-check" type="checkbox" name="files[]" value="<?=h($f)?>"><div class="name"><a class="filelink" href="<?=h($href)?>" target="_blank" rel="noopener" title="<?=h($f)?>"><?=h($icon)?> <?=h($f)?></a></div><div><span class="size"><?=fmt(filesize($path))?></span><span class="date"><?=h(date("Y-m-d H:i", filemtime($path)))?></span><a class="btn primary download-btn" href="<?=h($href)?>">Descargar</a></div></div><?php endforeach;?></div></form></section></div></div>
<?php if($activeJob): ?><script>
const job = <?=json_encode($activeJob)?>;
let doneReload = false;
async function pollJob(){
  try{
    const r = await fetch('/?ajax_log=' + encodeURIComponent(job), {cache:'no-store'});
    const d = await r.json();
    if(!d.ok) return;
    document.getElementById('pct').textContent = d.percent + '%';
    document.getElementById('bar').style.width = d.percent + '%';
    document.getElementById('stage').textContent = d.stage || '-';
    document.getElementById('speed').textContent = d.speed || '-';
    document.getElementById('eta').textContent = d.eta || '-';
    const log = document.getElementById('liveLog');
    log.textContent = d.log || (d.running ? 'Esperando salida...' : 'Trabajo finalizado sin salida adicional.');
    log.scrollTop = log.scrollHeight;
    if(d.message && !window.ytbToastShown){ window.ytbToastShown = true; showToast(d.message, 'bad'); }
    if(d.hide_panel){
      const card = document.getElementById('jobCard');
      if(card) card.remove();
      if(!doneReload){ doneReload = true; setTimeout(()=>location.href='/', 3200); }
      return;
    }
    if(!d.running && d.percent >= 100 && !doneReload){ doneReload = true; setTimeout(()=>location.href='/', 2500); }
  }catch(e){}
}
pollJob();
setInterval(pollJob, 1000);
</script><?php endif; ?><script>
function showToast(text, type='ok'){
  const el = document.createElement('div');
  el.className = 'notice ' + type;
  el.textContent = text;
  document.body.appendChild(el);
  setTimeout(()=>el.remove(), 3200);
}
function copyLink(href){
  const url = new URL(href, location.origin).href;
  navigator.clipboard?.writeText(url).then(()=>alert('Enlace copiado para IDM/XDM')) || prompt('Copia el enlace:', url);
}
function toggleAll(source){
  document.querySelectorAll('.file-check').forEach(x => x.checked = source.checked);
}
document.getElementById('bulkForm')?.addEventListener('submit', e => {
  const action = e.currentTarget.querySelector('[name="bulk_action"]').value;
  const count = document.querySelectorAll('.file-check:checked').length;
  if (!count) { e.preventDefault(); alert('Selecciona al menos un archivo'); return; }
  if (action === 'delete' && !confirm('Eliminar ' + count + ' archivo(s)?')) e.preventDefault();
});
</script><footer class="ytb-footer" style="margin:18px auto 0;max-width:1120px;padding:14px 18px;color:#94a3b8;font-size:12px;line-height:1.7;text-align:center;border-top:1px solid rgba(148,163,184,.18)"><div style="color:#38bdf8">Developer: Bywarrior</div><div style="color:#a78bfa">Code: Codex IA</div><div style="color:#fb7185">Server: El Tibor Guerrero Mexico</div></footer></body></html>
