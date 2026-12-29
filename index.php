<?php
/* Galeno Nine Box Mark 3 — base v2.3 de Yahir (colores planos de cuadrante) + ajustes Laura Trujillo/Bausch: Bajo-Medio-Alto, campos automaticos en gris, jefe directo/fecha de ingreso/antiguedad, promotability/readiness/feedback, planes 3 periodos con fechas, importar Excel/CSV y exportar Excel (.xlsx nativo). Diseno oscuro de ninebox.galeno.info en todo el sitio. */
ini_set('display_errors', '1');
error_reporting(E_ALL);
session_start();

function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function db() {
  static $pdo = null;
  if ($pdo) return $pdo;
  if (!is_dir(__DIR__ . '/data')) @mkdir(__DIR__ . '/data', 0777, true);
  if (!is_dir(__DIR__ . '/uploads')) @mkdir(__DIR__ . '/uploads', 0777, true);
  try {
    $pdo = new PDO('mysql:host=127.0.0.1;charset=utf8mb4', 'root', '', [
      PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 3
    ]);
    $pdo->exec("CREATE DATABASE IF NOT EXISTS galeno_ninebox CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE galeno_ninebox");
    $driver = 'mysql';
  } catch (Throwable $e) {
    $pdo = new PDO('sqlite:' . __DIR__ . '/data/galeno.db', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec("PRAGMA journal_mode=WAL");
    $driver = 'sqlite';
  }
  $pk = $driver === 'mysql' ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
  foreach ([
    "CREATE TABLE IF NOT EXISTS empleados (id $pk, num VARCHAR(30) UNIQUE, nombre VARCHAR(120), puesto VARCHAR(120), sede VARCHAR(80), area VARCHAR(80), jefe_id VARCHAR(30), rol VARCHAR(15) DEFAULT '', pass VARCHAR(120) DEFAULT 'galeno', activo INTEGER DEFAULT 1)",
    "CREATE TABLE IF NOT EXISTS ciclos (id $pk, nombre VARCHAR(40) UNIQUE, fecha_inicio DATE, fecha_fin DATE, activo INTEGER DEFAULT 0)",
    "CREATE TABLE IF NOT EXISTS evaluaciones (id $pk, colaborador_id VARCHAR(30), evaluador_id VARCHAR(30), ciclo_id INTEGER, calif_anual VARCHAR(20), desempeno INTEGER, potencial INTEGER, cuadrante VARCHAR(40), comentario TEXT, audio VARCHAR(255), fecha VARCHAR(40))",
    "CREATE TABLE IF NOT EXISTS notificaciones (id $pk, para VARCHAR(30), titulo VARCHAR(120), mensaje TEXT, leida INTEGER DEFAULT 0, fecha VARCHAR(40))"
  ] as $sql) { try { $pdo->exec($sql); } catch (Throwable $e) {} }
  // Migracion idempotente: solo agrega columnas que falten (MySQL y SQLite)
  $nuevas = [
    'empleados' => ['id_human'=>'VARCHAR(30)','jefe_directo'=>'VARCHAR(120)','fecha_ingreso'=>'VARCHAR(10)','antiguedad_ref'=>'VARCHAR(30)'],
    'evaluaciones' => ['promotability'=>'VARCHAR(120)','readiness'=>'VARCHAR(80)','feedback'=>'TEXT',
      'plan1_texto'=>'TEXT','plan1_inicio'=>'VARCHAR(10)','plan1_fin'=>'VARCHAR(10)',
      'plan2_texto'=>'TEXT','plan2_inicio'=>'VARCHAR(10)','plan2_fin'=>'VARCHAR(10)',
      'plan3_texto'=>'TEXT','plan3_inicio'=>'VARCHAR(10)','plan3_fin'=>'VARCHAR(10)']
  ];
  foreach ($nuevas as $tabla=>$cols) foreach ($cols as $col=>$tipo) {
    try { $pdo->query("SELECT $col FROM $tabla LIMIT 0"); }
    catch (Throwable $e) { try { $pdo->exec("ALTER TABLE $tabla ADD COLUMN $col $tipo"); } catch (Throwable $e2) {} }
  }
  try {
    if (!(int)$pdo->query("SELECT COUNT(*) FROM ciclos")->fetchColumn())
      $pdo->exec("INSERT INTO ciclos (nombre,fecha_inicio,fecha_fin,activo) VALUES ('Ciclo 2026-1','2026-01-01','2026-06-30',1)");
  } catch (Throwable $e) {}
  try {
    if (!(int)$pdo->query("SELECT COUNT(*) FROM empleados WHERE num='4820'")->fetchColumn())
      $pdo->exec("INSERT INTO empleados (num,nombre,puesto,sede,area,jefe_id,rol,pass) VALUES
        ('4820','Roberto Mendez','Gerente de distrito','CDMX','Ventas',NULL,'supervisor','galeno'),
        ('9001','Analista RH','Recursos Humanos','Corporativo','RH',NULL,'rh','galeno')");
  } catch (Throwable $e) {}
  return $pdo;
}
function q($sql,$p=[]){ $st=db()->prepare($sql); $st->execute($p); return $st; }
function rows($sql,$p=[]){ return q($sql,$p)->fetchAll(PDO::FETCH_ASSOC); }
function row($sql,$p=[]){ $r=q($sql,$p)->fetch(PDO::FETCH_ASSOC); return $r?:null; }
function notify($para,$titulo,$mensaje){ q("INSERT INTO notificaciones (para,titulo,mensaje,fecha) VALUES (?,?,?,?)",[$para,$titulo,$mensaje,date('d/m/Y H:i')]); }

const ANUAL_MAP = ['SUPERA'=>3,'ALCANZA'=>2,'PROGRESO'=>2,'BAJO'=>1];
const ANUAL_LABEL = [
  'SUPERA'  => 'Supera expectativas (Alto)',
  'ALCANZA' => 'Alcanza metas (Medio)',
  'PROGRESO'=> 'En progreso (Medio)',
  'BAJO'    => 'Por debajo de lo esperado (Bajo)'
];
const NIVELES = [3=>'Alto', 2=>'Medio', 1=>'Bajo'];
const PLANES = [1=>'Plan 0-90 días', 2=>'Plan 91-180 días', 3=>'Evaluación de resultados'];
function promoTabla(){
  return [
    'Buen Desempeño'   => ['Promovible', 'Listo ahora / 1–2 años'],
    'Comprometido'     => ['Valioso en su posición', 'No aplica / Por evaluar'],
    'Eficiente'        => ['Valioso en su posición', 'No aplica / Por evaluar'],
    'Enigma'           => ['Continuar desarrollando', '3+ años / Por evaluar'],
    'Fuerte Potencial' => ['Continuar desarrollando / Alto potencial', '1–2 años'],
    'Mantenedor'       => ['Continuar desarrollando', '1–2 años / 3+ años'],
    'Riesgo'           => ['Desajuste con la posición', 'No aplica / Por evaluar'],
    'Talento'          => ['Alto potencial', 'Listo ahora / 1–2 años'],
    'Cuestionable'     => ['Continuar desarrollando / Desajuste con la posición', 'Por evaluar'],
  ];
}
function norm($s){
  $s = strtr(mb_strtolower(trim((string)$s),'UTF-8'), ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','ñ'=>'n']);
  return preg_replace('/[^a-z0-9]/','',$s);
}
// Devuelve Y-m-d o '' (acepta dd/mm/aaaa, aaaa-mm-dd, 15-mar-2020 y numero de serie de Excel)
function fechaISO($s){
  $s = mb_strtolower(trim((string)$s),'UTF-8');
  if ($s==='') return '';
  if (preg_match('/^\d{5}$/',$s)) return gmdate('Y-m-d', ((int)$s - 25569) * 86400);
  $mes = ['ene'=>1,'feb'=>2,'mar'=>3,'abr'=>4,'may'=>5,'jun'=>6,'jul'=>7,'ago'=>8,'sep'=>9,'oct'=>10,'nov'=>11,'dic'=>12,'jan'=>1,'apr'=>4,'aug'=>8,'dec'=>12];
  if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/',$s,$m)) { $y=$m[1]; $mm=$m[2]; $d=$m[3]; }
  elseif (preg_match('#^(\d{1,2})[/\-. ]+(\d{1,2}|[a-z]{3,})\.?[/\-. ]+(\d{4}|\d{2})\b#',$s,$m)) {
    $d=$m[1]; $mm=ctype_digit($m[2]) ? $m[2] : ($mes[substr($m[2],0,3)] ?? 0); $y=(int)$m[3];
    if ($y<100) $y += $y>50 ? 1900 : 2000;
  } else return '';
  return checkdate((int)$mm,(int)$d,(int)$y) ? sprintf('%04d-%02d-%02d',$y,$mm,$d) : '';
}
function fechaMX($iso){ $p = $iso ? explode('-',$iso) : []; return count($p)===3 ? implode('/', array_reverse($p)) : (string)$iso; }
function antiguedad($e){
  $f = $e['fecha_ingreso'] ?? '';
  if (!$f) return (string)($e['antiguedad_ref'] ?? '');
  try { $ini = new DateTime($f); } catch (Throwable $ex) { return (string)($e['antiguedad_ref'] ?? ''); }
  $hoy = new DateTime('today');
  if ($ini > $hoy) return '';
  $a = $ini->diff($hoy)->y;
  return $a.($a===1?' año':' años');
}
function nivelNum($v){
  $n = norm($v);
  if (preg_match('/^[123]$/',$n)) return (int)$n;
  if (strpos($n,'alto')===0 || $n==='supera' || $n==='masdeloesperado') return 3;
  if (strpos($n,'medio')===0 || $n==='alcanza' || $n==='progreso' || $n==='moderado' || $n==='promedio') return 2;
  if (strpos($n,'bajo')===0 || strpos($n,'debajodelas')===0) return 1;
  return 0;
}
function desempenoDe($ev){ return (int)($ev['desempeno'] ?? 0) ?: (ANUAL_MAP[$ev['calif_anual'] ?? ''] ?? 0); }
// Campos automaticos de una evaluacion (tambien sirve para evaluaciones antiguas)
function autoCampos($ev){
  $c = $ev['cuadrante'] ?? '';
  $t = promoTabla()[$c] ?? ['',''];
  return ['promotability'=>$t[0], 'readiness'=>$t[1], 'feedback'=>($ev['feedback'] ?? '') ?: (cuadrantes()[$c]['desc'] ?? '')];
}

function leerCSV($file){
  $txt = file_get_contents($file);
  if (substr($txt,0,3)==="\xEF\xBB\xBF") $txt = substr($txt,3);
  if (!mb_check_encoding($txt,'UTF-8')) $txt = mb_convert_encoding($txt,'UTF-8','Windows-1252');
  $muestra = implode("\n", array_slice(explode("\n",$txt),0,15));
  $del = ','; foreach ([';',"\t"] as $d) if (substr_count($muestra,$d) > substr_count($muestra,$del)) $del = $d;
  $f = fopen('php://temp','r+'); fwrite($f,$txt); rewind($f);
  $filas = [];
  while (($r=fgetcsv($f,0,$del,'"',''))!==false) $filas[] = array_map(fn($v)=>trim((string)$v), $r);
  fclose($f);
  return $filas;
}
function claveColumna($titulo){
  $n = norm($titulo);
  $fijas = ['colaborador'=>'nombre','nombre'=>'nombre','nombredel' . 'empleado'=>'nombre','lider'=>'jefe_directo','clasificacionninebox'=>'cuadrante','id'=>'num','num'=>'num','no'=>'num','numero'=>'num','idhuman'=>'id_human','puesto'=>'puesto',
    'jefedirecto'=>'jefe_directo','fechadeingreso'=>'fecha_ingreso','fechaingreso'=>'fecha_ingreso','antiguedad'=>'antiguedad_ref',
    'desempeno'=>'desempeno','potencial'=>'potencial','cuadrante'=>'cuadrante','comentario'=>'comentario','sede'=>'sede','area'=>'area',
    'promotabilitysugerido'=>'promotability','promotability'=>'promotability','readynessorientativo'=>'readiness','readinessorientativo'=>'readiness','readiness'=>'readiness'];
  if (isset($fijas[$n])) return $fijas[$n];
  if (strpos($n,'feedback')===0) return 'feedback';
  $i = 0;
  if (strpos($n,'resultado')!==false) $i=3;
  elseif (preg_match('/91a?180/',$n)) $i=2;
  elseif (preg_match('/0a?90/',$n)) $i=1;
  if (!$i) return null;
  if (strpos($n,'inicio')!==false) return "plan{$i}_inicio";
  if (preg_match('/termino|fin$|fechafin/',$n)) return "plan{$i}_fin";
  return "plan{$i}_texto";
}
// Importa el formato del cliente (con encabezados) o el CSV simple por posicion.
// Recibe las filas ya leidas (de CSV o de Excel .xlsx): misma logica para ambos.
function importarFilas($filas){
  $map = []; $inicio = 0;
  foreach (array_slice($filas,0,15) as $i=>$r) {
    $claves = array_map('claveColumna',$r);
    if (in_array('nombre',$claves,true) && (in_array('colaborador',array_map('norm',$r),true) || in_array('lider',array_map('norm',$r),true) || in_array('clasificacionninebox',array_map('norm',$r),true))) {
      foreach ($claves as $c=>$k) if ($k && !isset($map[$k])) $map[$k]=$c;
      $inicio = $i+1; break;
    }
  }
  $simple = !$map;
  if ($simple) {
    $map = ['num'=>0,'nombre'=>1,'puesto'=>2,'sede'=>3,'area'=>4,'jefe_id'=>5,'rol'=>6];
    if (preg_match('/num|empleado|nombre/i', implode(' ',$filas[0] ?? []))) $inicio = 1;
  }
  $sups = [];
  foreach (rows("SELECT num,nombre FROM empleados WHERE rol='supervisor'") as $s) $sups[norm($s['nombre'])] = $s['num'];
  $ciclo = row("SELECT * FROM ciclos WHERE activo=1");
  $porNombre = []; foreach (cuadrantes() as $nom=>$x) $porNombre[norm($nom)] = $nom;
  $ok=0; $conEval=0; $omitidas=0;
  foreach (array_slice($filas,$inicio) as $r) {
    if (!array_filter($r,'strlen')) continue;
    $v = fn($k)=>isset($map[$k]) ? ($r[$map[$k]] ?? '') : '';
    $num = preg_replace('/^EMP-?/i','',$v('num') ?: $v('id_human'));
    $nombre = $v('nombre');
    if ($num==='' || $nombre==='') { $omitidas++; continue; }
    $datos = ['nombre'=>$nombre];
    foreach (['puesto','sede','area','id_human','jefe_directo','antiguedad_ref'] as $k) if ($v($k)!=='') $datos[$k]=$v($k);
    if (fechaISO($v('fecha_ingreso'))) $datos['fecha_ingreso'] = fechaISO($v('fecha_ingreso'));
    $jefe = $v('jefe_id') ?: ($sups[norm($v('jefe_directo'))] ?? '');
    if ($jefe!=='') $datos['jefe_id']=$jefe;
    if (preg_match('/^(supervisor|rh)$/i',$v('rol'))) $datos['rol']=strtolower($v('rol'));
    $ex = row("SELECT id FROM empleados WHERE num=?",[$num]);
    if ($ex) q("UPDATE empleados SET ".implode('=?,',array_keys($datos))."=? WHERE id=?", array_merge(array_values($datos),[$ex['id']]));
    else {
      $datos['num']=$num; $datos += ['rol'=>''];
      q("INSERT INTO empleados (".implode(',',array_keys($datos)).") VALUES (".implode(',',array_fill(0,count($datos),'?')).")", array_values($datos));
    }
    $ok++;
    if ($simple || !$ciclo) continue;

    $d = nivelNum($v('desempeno')); $pot = nivelNum($v('potencial'));
    if ((!$d || !$pot) && isset($porNombre[norm($v('cuadrante'))])) {
      $buscado = $porNombre[norm($v('cuadrante'))];
      for ($x=1;$x<=3;$x++) for ($y=1;$y<=3;$y++) if (cuadranteDe($x,$y)===$buscado) { $d=$x; $pot=$y; }
    }
    $prev = row("SELECT * FROM evaluaciones WHERE colaborador_id=? AND ciclo_id=? ORDER BY id DESC",[$num,$ciclo['id']]);
    $campos = [];
    if ($d && $pot) {
      $cuad = cuadranteDe($d,$pot);
      $auto = autoCampos(['cuadrante'=>$cuad, 'feedback'=>$v('feedback') ?: (($prev['cuadrante'] ?? '')===$cuad ? $prev['feedback'] : '')]);
      $campos = ['calif_anual'=>mb_strtoupper(NIVELES[$d]),'desempeno'=>$d,'potencial'=>$pot,'cuadrante'=>$cuad] + $auto;
    } elseif (!$prev) continue;
    foreach (PLANES as $i=>$x) {
      if ($v("plan{$i}_texto")!=='') $campos["plan{$i}_texto"]=$v("plan{$i}_texto");
      foreach (['inicio','fin'] as $t) if (fechaISO($v("plan{$i}_$t"))) $campos["plan{$i}_$t"]=fechaISO($v("plan{$i}_$t"));
    }
    if ($v('comentario')!=='') $campos['comentario']=$v('comentario');
    if (!$campos) continue;
    $campos['fecha'] = date('d/m/Y H:i');
    if ($prev) q("UPDATE evaluaciones SET ".implode('=?,',array_keys($campos))."=? WHERE id=?", array_merge(array_values($campos),[$prev['id']]));
    else {
      $emp = row("SELECT jefe_id FROM empleados WHERE num=?",[$num]);
      $campos += ['colaborador_id'=>$num,'evaluador_id'=>(string)($emp['jefe_id'] ?? ''),'ciclo_id'=>$ciclo['id']];
      q("INSERT INTO evaluaciones (".implode(',',array_keys($campos)).") VALUES (".implode(',',array_fill(0,count($campos),'?')).")", array_values($campos));
    }
    $conEval++;
  }
  return "Se importaron/actualizaron $ok registros ($conEval evaluaciones, $omitidas filas omitidas sin ID o nombre).";
}
function importarCSV($file){ return importarFilas(leerCSV($file)); }

// ---- Excel .xlsx nativo, sin librerias externas (ZipArchive + SimpleXML) ----
function xlsxDisponible(){ return class_exists('ZipArchive') && function_exists('simplexml_load_string'); }
function colIndiceXLSX($ref){
  if (!preg_match('/^([A-Z]+)/', strtoupper((string)$ref), $m)) return 0;
  $n = 0; foreach (str_split($m[1]) as $c) $n = $n*26 + (ord($c)-64);
  return $n-1;
}
function colLetraXLSX($i){
  $s = ''; $i++;
  while ($i > 0) { $r = ($i-1) % 26; $s = chr(65+$r).$s; $i = intdiv($i-1, 26); }
  return $s;
}
function textoNodosXLSX($nodo){
  $txt = '';
  foreach ($nodo->xpath('.//*[local-name()="t"]') ?: [] as $t) $txt .= (string)$t;
  return $txt;
}
// Lee la primera hoja de un .xlsx y devuelve filas de textos, igual que leerCSV.
function leerXLSX($file){
  if (!xlsxDisponible()) return null;
  $zip = new ZipArchive();
  if ($zip->open($file) !== true) return null;
  $compartidas = [];
  $ss = $zip->getFromName('xl/sharedStrings.xml');
  if ($ss !== false) {
    $xml = @simplexml_load_string($ss);
    if ($xml) foreach ($xml->xpath('//*[local-name()="si"]') ?: [] as $si) $compartidas[] = textoNodosXLSX($si);
  }
  // Primera hoja segun workbook.xml + relaciones; si no, sheet1 o la primera hoja del paquete.
  $hoja = null;
  $wb = $zip->getFromName('xl/workbook.xml');
  $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
  if ($wb !== false && $rels !== false) {
    $xwb = @simplexml_load_string($wb); $xrel = @simplexml_load_string($rels);
    if ($xwb && $xrel) {
      $hojas = $xwb->xpath('//*[local-name()="sheet"]') ?: [];
      if ($hojas) {
        $rid = '';
        foreach ($hojas[0]->attributes('r', true) as $k=>$v) if ($k === 'id') $rid = (string)$v;
        foreach ($xrel->xpath('//*[local-name()="Relationship"]') ?: [] as $rel) {
          if ((string)$rel['Id'] === $rid) {
            $destino = (string)$rel['Target'];
            $hoja = strpos($destino,'/') === 0 ? ltrim($destino,'/') : 'xl/'.ltrim($destino,'/');
            break;
          }
        }
      }
    }
  }
  if (!$hoja || $zip->locateName($hoja) === false) {
    $hoja = $zip->locateName('xl/worksheets/sheet1.xml') !== false ? 'xl/worksheets/sheet1.xml' : null;
    if (!$hoja) for ($i=0; $i<$zip->numFiles; $i++) {
      $nombre = $zip->getNameIndex($i);
      if (preg_match('#^xl/worksheets/[^/]+\.xml$#', $nombre)) { $hoja = $nombre; break; }
    }
  }
  if (!$hoja) { $zip->close(); return null; }
  $contenido = $zip->getFromName($hoja);
  $zip->close();
  if ($contenido === false) return null;
  $xml = @simplexml_load_string($contenido);
  if (!$xml) return null;
  $filas = [];
  foreach ($xml->xpath('//*[local-name()="row"]') ?: [] as $row) {
    $fila = [];
    foreach ($row->xpath('./*[local-name()="c"]') ?: [] as $c) {
      $idx = colIndiceXLSX((string)$c['r']);
      $tipo = (string)$c['t'];
      if ($tipo === 'inlineStr') $valor = textoNodosXLSX($c);
      else {
        $v = $c->xpath('./*[local-name()="v"]') ?: [];
        $valor = $v ? (string)$v[0] : '';
        if ($tipo === 's') $valor = $compartidas[(int)$valor] ?? '';
        elseif ($tipo === 'b') $valor = $valor === '1' ? 'TRUE' : 'FALSE';
        elseif (preg_match('/^(-?\d+)(?:\.0+)?$/', $valor, $m) || preg_match('/^(\d{5})\.\d+$/', $valor, $m)) $valor = $m[1];
      }
      $fila[$idx] = trim($valor);
    }
    if ($fila) { ksort($fila); $filas[] = array_map(fn($v)=>(string)$v, array_replace(array_fill(0, max(array_keys($fila))+1, ''), $fila)); }
    else $filas[] = [];
  }
  return $filas;
}
function importarArchivo($file, $nombre = ''){
  $ext = strtolower(pathinfo((string)$nombre, PATHINFO_EXTENSION));
  $magic = (string)@file_get_contents($file, false, null, 0, 2);
  if ($ext === 'xlsx' || $magic === 'PK') {
    if (!xlsxDisponible())
      return 'Este servidor no tiene ZipArchive/SimpleXML para leer Excel (.xlsx). Guarda el archivo como CSV y vuelve a importarlo; el CSV sigue funcionando.';
    $filas = leerXLSX($file);
    if ($filas === null || !$filas)
      return 'No se pudo leer el Excel (.xlsx). Verifica que sea un .xlsx valido o guardalo como CSV e intentalo de nuevo.';
    return importarFilas($filas);
  }
  return importarCSV($file);
}
// Genera un .xlsx con el estilo del Excel de antes: titulo combinado, encabezados
// negros, clasificacion/feedback con el color del cuadrante. Hoja "NineBox".
function generarXLSX($filas){
  if (!xlsxDisponible()) return null;
  $cols = 0; foreach ($filas as $f) $cols = max($cols, count($f));
  $ultima = colLetraXLSX(max(0,$cols-1));
  $totalFilas = count($filas) + 1; // + fila de titulo
  $anchos = [20,26,12,26,16,16,24,14,22,44,16,14,14,24,26,34,16,16,34,16,16,34,16,16,34,16,20,18,16];
  $colorEstilo = ['#FFC000'=>4,'#6699CC'=>5,'#55B03E'=>6,'#FF9300'=>7,'#F0462E'=>8];
  $cuadColor = [];
  foreach (cuadrantes() as $nom=>$x) $cuadColor[$nom] = $colorEstilo[strtoupper($x['color'])] ?? 3;
  $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
    .'<dimension ref="A1:'.$ultima.$totalFilas.'"/>'
    .'<sheetViews><sheetView workbookViewId="0"><pane ySplit="2" topLeftCell="A3" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
    .'<sheetFormatPr defaultRowHeight="15"/><cols>';
  for ($i=0; $i<$cols; $i++) $sheet .= '<col min="'.($i+1).'" max="'.($i+1).'" width="'.($anchos[$i] ?? 20).'" customWidth="1"/>';
  $sheet .= '</cols><sheetData>';
  $sheet .= '<row r="1" ht="26" customHeight="1"><c r="A1" t="inlineStr" s="2"><is><t xml:space="preserve">Galeno Nine Box · Consolidado</t></is></c></row>';
  foreach ($filas as $r=>$fila) {
    $fila = array_values($fila);
    $numFila = $r + 2;
    $alto = 30;
    if ($r > 0) $alto = max(30, min(78, (int)ceil(mb_strlen((string)($fila[9] ?? '')) / 40) * 15));
    $sheet .= '<row r="'.$numFila.'" ht="'.$alto.'" customHeight="1">';
    for ($c=0; $c<$cols; $c++) {
      $valor = $fila[$c] ?? '';
      if ($r === 0) $estilo = 1;
      elseif ($c === 8 || $c === 9) $estilo = $cuadColor[$fila[8] ?? ''] ?? 3;
      elseif (in_array($c, [15,18,21,24], true)) $estilo = 9;
      else $estilo = 3;
      $sheet .= '<c r="'.colLetraXLSX($c).$numFila.'" t="inlineStr" s="'.$estilo.'"><is><t xml:space="preserve">'.h($valor ?? '').'</t></is></c>';
    }
    $sheet .= '</row>';
  }
  $sheet .= '</sheetData><autoFilter ref="A2:'.$ultima.$totalFilas.'"/>'
    .'<mergeCells count="1"><mergeCell ref="A1:'.$ultima.'1"/></mergeCells></worksheet>';
  $borde = '<border><left style="thin"><color rgb="FFBFBFBF"/></left><right style="thin"><color rgb="FFBFBFBF"/></right><top style="thin"><color rgb="FFBFBFBF"/></top><bottom style="thin"><color rgb="FFBFBFBF"/></bottom></border>';
  $relleno = fn($rgb)=>'<fill><patternFill patternType="solid"><fgColor rgb="'.$rgb.'"/><bgColor rgb="'.$rgb.'"/></patternFill></fill>';
  $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
    .'<fonts count="3"><font><sz val="11"/><name val="Calibri"/></font>'
    .'<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
    .'<font><b/><sz val="16"/><name val="Calibri"/></font></fonts>'
    .'<fills count="8"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
    .$relleno('FF000000').$relleno('FFFFC000').$relleno('FF6699CC').$relleno('FF55B03E').$relleno('FFFF9300').$relleno('FFF0462E')
    .'</fills>'
    .'<borders count="2"><border/>'.$borde.'</borders>'
    .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
    .'<cellXfs count="10">'
    .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
    .'<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
    .'<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment vertical="center"/></xf>'
    .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>';
  for ($f=3; $f<=7; $f++)
    $styles .= '<xf numFmtId="0" fontId="1" fillId="'.$f.'" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>';
  $styles .= '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>'
    .'</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
  $partes = [
    '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
      .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
      .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
      .'<Default Extension="xml" ContentType="application/xml"/>'
      .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
      .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
      .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
    '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
      .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
      .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
    'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
      .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
      .'<sheets><sheet name="NineBox" sheetId="1" r:id="rId1"/></sheets></workbook>',
    'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
      .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
      .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
      .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
    'xl/styles.xml' => $styles,
    'xl/worksheets/sheet1.xml' => $sheet,
  ];
  $tmp = tempnam(sys_get_temp_dir(), 'ninebox');
  if ($tmp === false) return null;
  $zip = new ZipArchive();
  if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) { @unlink($tmp); return null; }
  foreach ($partes as $nombre=>$contenido) $zip->addFromString($nombre, $contenido);
  $zip->close();
  $binario = file_get_contents($tmp);
  @unlink($tmp);
  return $binario === false ? null : $binario;
}
function cuadrantes(){
  return [
    'Enigma'           => ['color'=>'#FFC000','desc'=>'Alto potencial no canalizado: requiere foco y acompanamiento.'],
    'Fuerte Potencial' => ['color'=>'#6699CC','desc'=>'Futuro lider: proyectar hacia retos mayores.'],
    'Talento'          => ['color'=>'#55B03E','desc'=>'Referente clave: retener y preparar para sucesion.'],
    'Cuestionable'     => ['color'=>'#FF9300','desc'=>'Desempeno inconsistente: clarificar expectativas.'],
    'Mantenedor'       => ['color'=>'#FFC000','desc'=>'Aporte estable: mantener motivado en su rol.'],
    'Buen Desempeño'   => ['color'=>'#6699CC','desc'=>'Excelente entrega operativa: expandir alcance.'],
    'Riesgo'           => ['color'=>'#F0462E','desc'=>'Bajo aporte: plan de mejora urgente o reubicacion.'],
    'Eficiente'        => ['color'=>'#FF9300','desc'=>'Cumplimiento estandar: capacitacion tecnica continua.'],
    'Comprometido'     => ['color'=>'#FFC000','desc'=>'Especialista en su funcion: tutor clave.'],
  ];
}
function cuadranteDe($d,$p){
  $m = [
    3 => [1=>'Enigma', 2=>'Fuerte Potencial', 3=>'Talento'],
    2 => [1=>'Cuestionable', 2=>'Mantenedor', 3=>'Buen Desempeño'],
    1 => [1=>'Riesgo', 2=>'Eficiente', 3=>'Comprometido'],
  ];
  return $m[$p][$d];
}
function matrixOrder(){
  return [
    ['Enigma','Fuerte Potencial','Talento'],
    ['Cuestionable','Mantenedor','Buen Desempeño'],
    ['Riesgo','Eficiente','Comprometido'],
  ];
}
function adjustColor($hex) {
  $hex = ltrim($hex,'#');
  if (strlen($hex)!==6) return '#E07820';
  $r=max(0,hexdec(substr($hex,0,2))-30); $g=max(0,hexdec(substr($hex,2,2))-20); $b=max(0,hexdec(substr($hex,4,2))-10);
  return sprintf('#%02x%02x%02x',$r,$g,$b);
}
function renderMatrix($counts, $highlight = null) {
  $cq = cuadrantes();
  $html = '<div class="nb-grid" id="nbGrid">';
  foreach (matrixOrder() as $row) {
    $html .= '<div class="nb-row">';
    foreach ($row as $name) {
      $n = (int)($counts[$name] ?? 0);
      $col = $cq[$name]['color'] ?? '#F0A020';
      $sel = ($highlight === $name) ? ' nb-sel' : '';
      $html .= '<div class="nb-cell'.$sel.'" data-q="'.h($name).'" style="background:'.$col.'"><span class="nb-label">'.h($name).'</span><span class="nb-num">'.$n.'</span></div>';
    }
    $html .= '</div>';
  }
  $html .= '</div>';
  return $html;
}
function renderAudioPanel($num) {
  $ev = row("SELECT * FROM evaluaciones WHERE colaborador_id=?",[$num]);
  $e = row("SELECT * FROM empleados WHERE num=?",[$num]);
  if (!$ev || empty($ev['audio']) || !$e) return '';
  return '<div class="audio-panel" id="audioPanel">
    <div class="audio-head">
      <div class="avatar">'.h(mb_substr($e['nombre'],0,1)).'</div>
      <div><strong>'.h($e['nombre']).'</strong><br><span class="muted">No. '.h($e['num']).' · '.h($e['puesto']).' · '.h($ev['cuadrante']).'</span></div>
    </div>
    <audio controls autoplay src="'.h($ev['audio']).'" style="width:100%;margin-top:10px"></audio>
    '.($ev['comentario']?'<p class="muted" style="margin-top:8px">'.h($ev['comentario']).'</p>':'').'
  </div>';
}

$user = $_SESSION['user'] ?? null;
$ERR = '';
$MSG = '';
$accion = $_POST['accion'] ?? ($_GET['accion'] ?? '');
$p = $_GET['p'] ?? '';
$play = $_GET['play'] ?? '';

if ($accion === 'login') {
  try {
    $st = row("SELECT * FROM empleados WHERE num=? AND activo=1", [trim($_POST['num']??'')]);
    $pass = trim($_POST['pass']??'');
    if ($st && !empty($st['rol']) && ($pass==='galeno' || $pass===(string)($st['pass']??''))) {
      $_SESSION['user'] = ['num'=>$st['num'],'nombre'=>$st['nombre'],'rol'=>$st['rol']];
      header('Location: ?p='.($st['rol']==='rh'?'rh':'equipo')); exit;
    }
    $ERR = 'Numero, contrasena o rol incorrectos.';
  } catch (Throwable $e) { $ERR = 'Error BD: '.$e->getMessage(); }
}
if ($accion === 'logout') { session_destroy(); header('Location: ?'); exit; }

if ($accion === 'reiniciar' && $user && $user['rol']==='rh') {
  // borra evaluaciones, notificaciones y colaboradores de prueba (no toca 4820/9001)
  q("DELETE FROM evaluaciones");
  q("DELETE FROM notificaciones");
  q("DELETE FROM empleados WHERE num NOT IN ('4820','9001')");
  // limpia archivos de audio
  foreach (glob(__DIR__.'/uploads/audio_*') ?: [] as $f) @unlink($f);
  notify('9001','Reinicio','Se borraron evaluaciones, notificaciones y personal de prueba.');
  header('Location: ?p=rh'); exit;
}

if ($accion === 'guardar_eval' && $user && $user['rol']==='supervisor') {
  $ac = (int)($_POST['desempeno']??0); $pot = (int)($_POST['potencial']??0);
  if (isset(NIVELES[$ac]) && isset(NIVELES[$pot])) {
    $a = mb_strtoupper(NIVELES[$ac]);
    $colab = row("SELECT * FROM empleados WHERE num=? AND jefe_id=?", [$_POST['colab']??'', $user['num']]);
    $ciclo = row("SELECT * FROM ciclos WHERE activo=1");
    if ($colab && $ciclo) {
      $audio = null;
      if (!empty($_FILES['audio']['tmp_name']) && is_uploaded_file($_FILES['audio']['tmp_name']) && $_FILES['audio']['size']<8*1024*1024) {
        $ext = pathinfo($_FILES['audio']['name'], PATHINFO_EXTENSION) ?: 'webm';
        $ext = preg_replace('/[^a-z0-9]/i','',$ext) ?: 'webm';
        $audio = 'uploads/audio_'.preg_replace('/[^a-zA-Z0-9_-]/','',$_POST['colab']).'_'.bin2hex(random_bytes(3)).'.'.$ext;
        move_uploaded_file($_FILES['audio']['tmp_name'], __DIR__.'/'.$audio);
      }
      $prev = row("SELECT * FROM evaluaciones WHERE colaborador_id=? AND ciclo_id=? ORDER BY id DESC", [$_POST['colab'],$ciclo['id']]);
      $cuad = cuadranteDe($ac,$pot);
      $auto = autoCampos(['cuadrante'=>$cuad, 'feedback'=>($prev['cuadrante'] ?? '')===$cuad ? $prev['feedback'] : '']);
      $campos = ['evaluador_id'=>$user['num'],'calif_anual'=>$a,'desempeno'=>$ac,'potencial'=>$pot,'cuadrante'=>$cuad,
        'comentario'=>trim($_POST['comentario']??''),'audio'=>$audio ?: ($prev['audio'] ?? null),'fecha'=>date('d/m/Y H:i')] + $auto;
      foreach (PLANES as $i=>$x) {
        $campos["plan{$i}_texto"] = trim($_POST["plan{$i}_texto"]??'');
        $campos["plan{$i}_inicio"] = fechaISO($_POST["plan{$i}_inicio"]??'');
        $campos["plan{$i}_fin"] = fechaISO($_POST["plan{$i}_fin"]??'');
      }
      if ($prev) q("UPDATE evaluaciones SET ".implode('=?,',array_keys($campos))."=? WHERE id=?", array_merge(array_values($campos),[$prev['id']]));
      else {
        $campos += ['colaborador_id'=>$_POST['colab'],'ciclo_id'=>$ciclo['id']];
        q("INSERT INTO evaluaciones (".implode(',',array_keys($campos)).") VALUES (".implode(',',array_fill(0,count($campos),'?')).")", array_values($campos));
      }
      $jd = trim($_POST['jefe_directo']??''); $fi = fechaISO($_POST['fecha_ingreso']??'');
      if ($jd!=='' || $fi!=='')
        q("UPDATE empleados SET jefe_directo=?, fecha_ingreso=? WHERE id=?",
          [$jd!=='' ? $jd : ($colab['jefe_directo'] ?? ''), $fi!=='' ? $fi : ($colab['fecha_ingreso'] ?? ''), $colab['id']]);
    }
  }
  header('Location: ?p=equipo'); exit;
}
if ($accion === 'enviar_rh' && $user && $user['rol']==='supervisor') {
  $n = (int)row("SELECT COUNT(*) AS n FROM empleados WHERE jefe_id=? AND activo=1",[$user['num']])['n'];
  $e = (int)row("SELECT COUNT(*) AS n FROM evaluaciones ev JOIN empleados em ON em.num=ev.colaborador_id WHERE em.jefe_id=? AND em.activo=1",[$user['num']])['n'];
  if ($e>=$n && $n>0) {
    notify('9001','Envio recibido',$user['nombre']." envio $e evaluaciones.");
    notify($user['num'],'Envio confirmado',"RH recibio tus $e evaluaciones.");
  }
  header('Location: ?p=equipo'); exit;
}
if ($accion === 'recordar' && $user && $user['rol']==='rh') {
  if (!empty($_POST['sup'])) notify($_POST['sup'],'Recordatorio RH','RH te recuerda completar la evaluacion de '.($_POST['quien']??''));
  header('Location: ?p=rh'); exit;
}
if (($accion === 'importar_csv' || $accion === 'importar') && $user && $user['rol']==='rh') {
  $up = $_FILES['archivo'] ?? ($_FILES['csv'] ?? []);
  $file = $up['tmp_name'] ?? '';
  $res = 'No se pudo leer el archivo.';
  if ($file && is_readable($file)) $res = importarArchivo($file, $up['name'] ?? '');
  notify('9001','Importacion',$res);
  header('Location: ?p=rh'); exit;
}
// Filas de exportacion (encabezado + evaluaciones) con todos los campos nuevos; sirve para la exportacion a Excel.
function datosExportacion(){
  // Orden y etiquetas del Excel de antes (ninebox_galeno.xlsx) + campos nuevos.
  $head = ['Líder','Nombre del empleado','No.','Puesto','Sede','Área','Desempeño','Potencial','Clasificación Nine Box','Feedback',
    'Fecha de Ingreso','Antigüedad','ID HUMAN','Promotability sugerido','Readiness orientativo'];
  foreach (PLANES as $t) array_push($head, $t, "$t - fecha inicio", "$t - fecha término");
  array_push($head,'Comentario','Evaluador','Calificación registrada','Fecha evaluación','Nota de voz');
  $etqDes = [3=>'Más de lo esperado',2=>'Moderado',1=>'Debajo de las expectativas'];
  $etqPot = [3=>'Alto',2=>'Promedio',1=>'Bajo'];
  $filas = [$head];
  foreach (rows("SELECT ev.*,em.nombre,em.puesto,em.id_human,em.jefe_directo,em.fecha_ingreso,em.antiguedad_ref,em.sede,em.area,j.nombre AS jefe_nombre FROM evaluaciones ev JOIN empleados em ON em.num=ev.colaborador_id LEFT JOIN empleados j ON j.num=em.jefe_id ORDER BY em.nombre") as $d) {
    $auto = autoCampos($d);
    $fila = [$d['jefe_directo'] ?: ($d['jefe_nombre'] ?: ''),$d['nombre'],$d['colaborador_id'],$d['puesto'],$d['sede'],$d['area'],
      $etqDes[desempenoDe($d)] ?? '',$etqPot[(int)$d['potencial']] ?? '',$d['cuadrante'],$auto['feedback'],
      fechaMX($d['fecha_ingreso']),antiguedad($d),$d['id_human'],$auto['promotability'],$auto['readiness']];
    foreach (PLANES as $i=>$t) array_push($fila, $d["plan{$i}_texto"], fechaMX($d["plan{$i}_inicio"]), fechaMX($d["plan{$i}_fin"]));
    array_push($fila,$d['comentario'],$d['evaluador_id'],$d['calif_anual'],$d['fecha'],$d['audio']);
    $filas[] = $fila;
  }
  return $filas;
}
if (($p==='exportar_excel' || $p==='exportar_xlsx') && $user && $user['rol']==='rh') {
  $binario = generarXLSX(datosExportacion());
  if ($binario === null) {
    header('Content-Type: text/html; charset=utf-8');
    echo '<p>Este servidor no tiene ZipArchive/SimpleXML para generar Excel (.xlsx). '
      .'Pide al administrador del servidor activar ZipArchive/SimpleXML para poder exportar en Excel. '
      .'<a href="?p=rh">Volver al panel RH</a></p>';
    exit;
  }
  header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
  header('Content-Disposition: attachment; filename=ninebox_galeno.xlsx');
  header('Content-Length: '.strlen($binario));
  echo $binario; exit;
}
try { db(); } catch (Throwable $e) { $ERR = 'No se pudo iniciar BD: '.$e->getMessage(); }
?>
<!DOCTYPE html>
<html lang="es" data-theme="dark">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>Galeno Nine Box</title>
<style>
:root{--bg:#0b1220;--bg2:#0e1626;--card:#151d2b;--card2:#1a2436;--line:#2a3648;--txt:#f2f5f9;--muted:#9aa7ba;--input:#2b3850;--orange:#f26a1b;--orange2:#d63c14}
html[data-theme="light"]{--bg:#eef1f6;--bg2:#e6ebf2;--card:#ffffff;--card2:#f4f6fa;--line:#d8dee8;--txt:#16202e;--muted:#5d6b7d;--input:#ffffff}
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Segoe UI',system-ui,sans-serif;min-height:100vh;padding:26px 22px;color:var(--txt);
background-color:var(--bg);
background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='120' height='90' viewBox='0 0 120 90'%3E%3Cg fill='none' stroke='%231c2a42' stroke-width='1.4'%3E%3Ccircle cx='30' cy='30' r='16'/%3E%3Ccircle cx='30' cy='30' r='7'/%3E%3Cpath d='M14 30h9M37 30h9M30 14v9M30 37v9'/%3E%3Ccircle cx='90' cy='70' r='16'/%3E%3Ccircle cx='90' cy='70' r='7'/%3E%3Cpath d='M74 70h9M97 70h9M90 54v9M90 77v9'/%3E%3C/g%3E%3C/svg%3E")}
html[data-theme="light"] body{background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='120' height='90' viewBox='0 0 120 90'%3E%3Cg fill='none' stroke='%23d3dbe6' stroke-width='1.4'%3E%3Ccircle cx='30' cy='30' r='16'/%3E%3Ccircle cx='30' cy='30' r='7'/%3E%3Ccircle cx='90' cy='70' r='16'/%3E%3Ccircle cx='90' cy='70' r='7'/%3E%3C/g%3E%3C/svg%3E")}
.wrap{max-width:1180px;margin:0 auto;position:relative}
.theme-toggle{position:absolute;top:0;right:0;background:none;border:none;color:var(--txt);font-size:20px;cursor:pointer;padding:6px 10px;z-index:5}
.logo{font-size:11px;letter-spacing:2.5px;color:var(--orange);font-weight:800;text-transform:uppercase}
.brand-logo{height:64px;background:#fff;border-radius:12px;padding:8px 16px;display:inline-block}
h1{font-size:34px;margin:4px 0;color:var(--txt);font-weight:800}
h2{font-size:22px;margin-bottom:12px;color:var(--txt)}
.sub{color:#c8a37e;font-size:14px}
.card{background:var(--card);border-radius:14px;padding:22px;margin-bottom:16px;border:1px solid var(--line)}
label{display:block;font-size:13px;font-weight:600;color:var(--txt);margin-bottom:6px}
input,select,textarea{width:100%;padding:12px;border:1px solid var(--line);border-radius:9px;font-size:14px;margin-bottom:12px;background:var(--input);color:var(--txt);font-family:inherit}
input::placeholder,textarea::placeholder{color:var(--muted)}
input:focus,select:focus,textarea:focus{border-color:var(--orange);outline:none;box-shadow:0 0 0 3px rgba(242,106,27,.25)}
.btn{padding:12px 20px;border:none;border-radius:9px;font-size:14px;font-weight:700;cursor:pointer;
background:linear-gradient(90deg,#f57c1f,#e63e12);color:#fff;text-decoration:none;display:inline-block}
.btn.gray{background:#5b6a7d;color:#fff}
.btn.danger{background:linear-gradient(90deg,#e05040,#c03028)}
.err{color:#ff7a6b;font-size:13px;margin:8px 0}
table{width:100%;border-collapse:collapse;font-size:13px}
th,td{text-align:left;padding:10px 6px;border-bottom:1px solid var(--line);vertical-align:top;color:var(--txt)}
th{font-size:11px;text-transform:uppercase;color:var(--muted)}
.tag{display:inline-block;padding:3px 9px;border-radius:999px;font-size:10px;font-weight:800;color:#fff}
.t-eval{background:#3A9B5C}.t-pend{background:#D94040}
.stats{display:flex;gap:14px;flex-wrap:wrap;margin-bottom:16px}
.stat{flex:1;min-width:150px;background:#10151d;border:1px solid var(--line);border-radius:12px;padding:18px}
html[data-theme="light"] .stat{background:#fff}
.stat .n{font-size:28px;font-weight:800}
.stat .l{font-size:11px;color:var(--muted);text-transform:uppercase;margin-top:4px;letter-spacing:1px}
.topbar{display:flex;justify-content:space-between;align-items:flex-end;margin-bottom:18px;flex-wrap:wrap;gap:8px;padding-right:52px}
.pill{background:#fff;color:#16202e;border-radius:999px;padding:8px 16px;font-size:13px;font-weight:600;text-decoration:none;border:none;cursor:pointer;font-family:inherit}
.pill.light{background:#fff;color:#16202e}
.linklike{color:#f58a3c;font-weight:700;text-decoration:none;font-size:13px;background:none;border:none;cursor:pointer;padding:0;font-family:inherit}
.grid2{display:grid;grid-template-columns:1fr 1fr;gap:14px}
@media(max-width:720px){.grid2{grid-template-columns:1fr}body{padding:14px}.card{padding:16px}.bar-name{width:105px!important}h1{font-size:26px}}
.login-shell{max-width:920px;margin:4vh auto 0;display:grid;grid-template-columns:1fr 1.25fr;border-radius:22px;overflow:hidden;border:1px solid var(--line);box-shadow:0 24px 60px -20px rgba(0,0,0,.6)}
@media(max-width:760px){.login-shell{grid-template-columns:1fr}}
.login-left{background:linear-gradient(165deg,#f57c1f 0%,#ee4d12 55%,#d92b0e 100%);padding:38px 34px;color:#fff;display:flex;flex-direction:column;min-height:560px;position:relative;overflow:hidden}
.login-left .brand-logo{align-self:flex-start;height:78px}
.login-badge{align-self:flex-start;margin-top:64px;border:1px solid rgba(255,255,255,.55);border-radius:999px;padding:5px 14px;font-size:13px}
.login-left h2{font-size:38px;line-height:1.12;margin:18px 0 14px;color:#fff}
.login-left p{font-size:15px;line-height:1.5;max-width:300px}
.login-metrix{margin-top:auto;padding-top:40px;display:flex;align-items:center;gap:10px;font-size:17px}
.login-metrix img{height:30px}
.login-right{background:var(--card);padding:48px 44px;position:relative}
.login-right .welcome{color:#5b9bd5;font-size:13px;font-weight:700;margin-bottom:10px}
.login-right h1{font-size:32px}
.login-right h1 span{color:var(--muted);font-weight:400}
.login-right .sub{color:var(--muted);margin-bottom:34px}
.login-nums{display:flex;gap:14px;justify-content:center;margin-top:22px;flex-wrap:wrap}
.login-num{background:#fff;border:none;border-radius:12px;padding:14px 16px;cursor:pointer;color:#16202e;min-width:180px;flex:1;text-align:center;font-family:inherit;font-size:14px}
.login-num strong{display:block;font-size:19px;color:#e63e12;margin-bottom:2px}
.footer-note{text-align:center;color:var(--muted);font-size:12px;margin-top:22px}
.voice-box{border:2px dashed var(--line);border-radius:12px;padding:18px;background:#0d1117;text-align:center;margin-bottom:12px}
html[data-theme="light"] .voice-box{background:var(--card2)}
.notif{border-left:4px solid #b8860b;background:#2a2410;border-radius:8px;padding:12px;margin-bottom:8px;font-size:13px;color:#f0d9a0}
html[data-theme="light"] .notif{background:#fff6dd;color:#6b5510}
.avatar{width:52px;height:52px;border-radius:50%;background:linear-gradient(135deg,#f57c1f,#e63e12);color:#fff;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:20px;flex-shrink:0}
.profile{display:flex;gap:14px;align-items:center;margin-bottom:16px}
.muted{color:var(--muted);font-size:13px}
.nb-grid{display:flex;flex-direction:column;gap:10px;margin:12px 0}
.nb-row{display:grid;grid-template-columns:1fr 1fr 1fr;gap:10px}
.nb-cell{border-radius:10px;padding:16px 8px;text-align:center;color:#fff;min-height:78px;display:flex;flex-direction:column;justify-content:center;align-items:center;transition:transform .15s,box-shadow .15s}
.nb-cell.nb-sel{transform:scale(1.03);box-shadow:0 0 0 3px #fff;z-index:1}
.nb-label{font-size:12px;font-weight:600;margin-bottom:2px}
.nb-num{font-size:26px;font-weight:800;line-height:1}
.audio-panel{background:var(--card2);border:1px solid var(--line);border-radius:14px;padding:16px;margin-top:14px}
.audio-head{display:flex;gap:12px;align-items:center}
.bar-row{display:flex;align-items:center;gap:8px;margin:7px 0;font-size:12px}
.bar-name{width:150px;text-align:right;font-weight:600;color:var(--muted);font-size:12px}
.bar-track{flex:1;background:var(--line);border-radius:6px;overflow:hidden;height:18px}
.bar-fill{height:18px;border-radius:6px;transition:width .4s}
.auto{background:#39445a;color:#c3ccd9;cursor:default}
html[data-theme="light"] .auto{background:#e8ecf2;color:#5d6b7d}
input.auto:focus,textarea.auto:focus{border-color:var(--line);box-shadow:none}
.grid3{display:grid;grid-template-columns:repeat(3,1fr);gap:0 14px}
@media(max-width:720px){.grid3{grid-template-columns:1fr}}
.plan{border:1px solid var(--line);border-radius:12px;padding:12px 12px 0;margin-bottom:12px}
.scroll{overflow-x:auto}
.toast{position:fixed;left:50%;bottom:22px;transform:translateX(-50%) translateY(20px);background:#f57c1f;color:#fff;padding:12px 18px;border-radius:12px;font-size:14px;font-weight:700;box-shadow:0 10px 30px -8px rgba(0,0,0,.5);opacity:0;pointer-events:none;transition:.25s;z-index:50;max-width:92vw;text-align:center}
.toast.show{opacity:1;transform:translateX(-50%) translateY(0)}
details p{margin-top:6px}
</style>
</head>
<body>
<div class="wrap"><button class="theme-toggle" id="themeToggle" type="button" title="Cambiar tema" aria-label="Cambiar tema">☾</button>
<?php if (!$user): ?>
  <div class="login-shell">
    <div class="login-left">
      <img class="brand-logo" src="https://ninebox.galeno.info/img/Galeno-NineBox.svg" alt="Galeno Nine Box" onerror="this.outerHTML='<div class=&quot;logo&quot; style=&quot;color:#fff&quot;>Galeno Nine Box</div>'" />
      <span class="login-badge">Nine Box</span>
      <h2>Evaluación de<br>talento</h2>
      <p>Supervisor y Recursos Humanos · notas de voz · matriz Nine Box · Excel nativo</p>
      <div class="login-metrix"><img src="https://ninebox.galeno.info/img/MetrixNetworks-blanco.svg" alt="Metrix Networks" onerror="this.remove()" /><span>Metrix Networks</span></div>
    </div>
    <div class="login-right">
      <p class="welcome">Bienvenido/a a Galeno Nine Box</p>
      <h1>Acceso <span>/ Login</span></h1>
      <p class="sub">Ingresa tus datos para continuar.</p>
      <?php if ($ERR): ?><p class="err"><?= h($ERR) ?></p><?php endif; ?>
      <form method="post">
        <input type="hidden" name="accion" value="login" />
        <label>Numero de empleado</label>
        <input name="num" required autocomplete="username" placeholder="Escribe tu usuario 4820 o 9001" />
        <label>Contraseña</label>
        <input name="pass" type="password" required autocomplete="current-password" placeholder="Escribe tu contraseña" />
        <button class="btn" style="width:100%;padding:15px">Iniciar sesión</button>
      </form>
      <div class="login-nums">
        <button type="button" class="login-num" onclick="document.querySelector('[name=num]').value='4820';document.querySelector('[name=pass]').value='galeno'"><strong>4820</strong>Supervisor</button>
        <button type="button" class="login-num" onclick="document.querySelector('[name=num]').value='9001';document.querySelector('[name=pass]').value='galeno'"><strong>9001</strong>Recursos Humanos</button>
      </div>
    </div>
  </div>
  <p class="footer-note">Galeno &nbsp;-&nbsp; Nine Box &nbsp;-&nbsp; Mark 3</p>

<?php elseif ($user['rol']==='supervisor' && $p==='evaluar'):
  $e = row("SELECT * FROM empleados WHERE num=? AND jefe_id=?", [$_GET['id']??'', $user['num']]);
  if (!$e) { echo '<div class="card"><p>Colaborador no valido. <a class="linklike" href="?p=equipo">Volver</a></p></div>'; }
  else {
    $ev = row("SELECT * FROM evaluaciones WHERE colaborador_id=? ORDER BY id DESC", [$e['num']]);
    $jefeDir = $e['jefe_directo'] ?: $user['nombre'];
    $gridJs = json_encode([
      '3'=>['1'=>'Enigma','2'=>'Fuerte Potencial','3'=>'Talento'],
      '2'=>['1'=>'Cuestionable','2'=>'Mantenedor','3'=>'Buen Desempeño'],
      '1'=>['1'=>'Riesgo','2'=>'Eficiente','3'=>'Comprometido'],
    ]);
    $descJs = json_encode(array_map(fn($v)=>$v['desc'], cuadrantes()));
    $promoJs = json_encode(promoTabla());
    $savedJs = json_encode(['cuadrante'=>$ev['cuadrante'] ?? '', 'feedback'=>$ev['feedback'] ?? '']);
?>
  <div class="topbar">
    <div><img class="brand-logo" src="https://ninebox.galeno.info/img/Galeno-NineBox.svg" alt="Galeno Nine Box" onerror="this.outerHTML='<div class=&quot;logo&quot;>Galeno Nine Box · Mark 3</div>'" /><h1>Evaluar colaborador</h1></div>
    <a class="pill light" href="?p=equipo">← Volver</a>
  </div>
  <div class="card">
    <div class="profile">
      <div class="avatar"><?= h(mb_substr($e['nombre'],0,1)) ?></div>
      <div><strong style="font-size:17px"><?= h($e['nombre']) ?></strong><br><span class="muted"><?= h($e['puesto']) ?> · No. <?= h($e['num']) ?> · <?= h($e['sede']?:'') ?></span></div>
    </div>

    <form method="post" enctype="multipart/form-data" id="formEval">
      <input type="hidden" name="accion" value="guardar_eval" />
      <input type="hidden" name="colab" value="<?= h($e['num']) ?>" />
      <div class="grid3">
        <div><label>Jefe directo</label><input name="jefe_directo" maxlength="120" value="<?= h($jefeDir) ?>" /></div>
        <div><label>Fecha de ingreso</label><input type="date" name="fecha_ingreso" id="fIngreso" max="<?= date('Y-m-d') ?>" value="<?= h($e['fecha_ingreso']) ?>" /></div>
        <div><label>Antigüedad</label><input class="auto" id="autoAnt" readonly value="<?= h(antiguedad($e)) ?>" data-ref="<?= h($e['antiguedad_ref']) ?>" /></div>
      </div>
      <div class="grid2">
        <?php foreach (['desempeno'=>['Desempeño','selDes',$ev ? desempenoDe($ev) : 0], 'potencial'=>['Potencial','selPot',(int)($ev['potencial']??0)]] as $campo=>[$lbl,$id,$val]): ?>
        <div>
          <label><?= $lbl ?></label>
          <select name="<?= $campo ?>" id="<?= $id ?>" required>
            <option value="">— Selecciona —</option>
            <?php foreach (NIVELES as $k=>$n): ?><option value="<?= $k ?>" <?= $val===$k?'selected':'' ?>><?= $n ?></option><?php endforeach; ?>
          </select>
        </div>
        <?php endforeach; ?>
      </div>

      <div id="resultadoBox" style="display:none;border-radius:12px;padding:14px 16px;color:#fff;margin:4px 0 14px;font-weight:600">
        <div id="resultadoNombre" style="font-size:16px"></div>
        <div id="resultadoDesc" style="font-size:13px;font-weight:400;opacity:.95;margin-top:4px"></div>
      </div>

      <div class="grid3">
        <div><label>Cuadrante</label><input class="auto" id="autoCuad" readonly /></div>
        <div><label>Promotability sugerido</label><textarea class="auto" id="autoPromo" rows="2" readonly></textarea></div>
        <div><label>Readiness orientativo</label><textarea class="auto" id="autoReady" rows="2" readonly></textarea></div>
      </div>
      <label>Feedback recomendado</label>
      <textarea class="auto" id="autoFeed" rows="2" readonly></textarea>

      <h2>Plan de desarrollo</h2>
      <?php foreach (PLANES as $i=>$titulo): ?>
      <div class="plan">
        <label><?= h($titulo) ?> — acciones y seguimiento</label>
        <textarea name="plan<?= $i ?>_texto" rows="3"><?= h($ev["plan{$i}_texto"]??'') ?></textarea>
        <div class="grid2">
          <div><label>Fecha de inicio</label><input type="date" class="f-ini" name="plan<?= $i ?>_inicio" value="<?= h($ev["plan{$i}_inicio"]??'') ?>" /></div>
          <div><label>Fecha de término</label><input type="date" class="f-fin" name="plan<?= $i ?>_fin" value="<?= h($ev["plan{$i}_fin"]??'') ?>" /></div>
        </div>
      </div>
      <?php endforeach; ?>

      <label>Comentario escrito</label>
      <textarea name="comentario" rows="3" placeholder="Fortalezas, areas de oportunidad, compromisos..."><?= h($ev['comentario']??'') ?></textarea>
      <label>Nota de voz</label>
      <div class="voice-box">
        <?php if (!empty($ev['audio'])): ?><audio controls src="<?= h($ev['audio']) ?>" style="width:100%;max-width:360px"></audio><p class="muted" style="margin:6px 0">Puedes regrabar abajo.</p><?php endif; ?>
        <button type="button" class="btn" id="btnRec">Grabar voz</button>
        <button type="button" class="btn danger" id="btnStop" style="display:none">Detener</button>
        <audio id="prevAudio" controls style="display:none;margin-top:8px;width:100%;max-width:360px"></audio>
      </div>
      <button class="btn" type="submit">Guardar evaluacion</button>
      <a class="btn gray" href="?p=equipo">Cancelar</a>
    </form>
  </div>
<script>
const PROMO = <?= $promoJs ?>;
const SAVED = <?= $savedJs ?>;
const GRID = <?= $gridJs ?>;
const DESC = <?= $descJs ?>;
const COLORS = {
  'Enigma':'#FFC000','Fuerte Potencial':'#6699CC','Talento':'#55B03E',
  'Cuestionable':'#FF9300','Mantenedor':'#FFC000','Buen Desempeño':'#6699CC',
  'Riesgo':'#F0462E','Eficiente':'#FF9300','Comprometido':'#FFC000'
};
function setAuto(name){
  const t = PROMO[name] || ['',''];
  document.getElementById('autoCuad').value = name;
  document.getElementById('autoPromo').value = t[0];
  document.getElementById('autoReady').value = t[1];
  document.getElementById('autoFeed').value = (name && name===SAVED.cuadrante && SAVED.feedback) || DESC[name] || '';
}
function updateResultado(){
  const d = document.getElementById('selDes').value;
  const p = document.getElementById('selPot').value;
  const box = document.getElementById('resultadoBox');
  if (!d || !p) { box.style.display = 'none'; setAuto(''); return; }
  const name = GRID[p][d];
  box.style.display = 'block';
  box.style.background = COLORS[name] || '#E07820';
  document.getElementById('resultadoNombre').textContent = name;
  document.getElementById('resultadoDesc').textContent = DESC[name] || '';
  setAuto(name);
}
function updateAntiguedad(){
  const out = document.getElementById('autoAnt');
  const v = document.getElementById('fIngreso').value;
  if (!v) { out.value = out.dataset.ref; return; }
  const [y,m,d] = v.split('-').map(Number), h = new Date();
  let a = h.getFullYear() - y;
  if (h.getMonth()+1 < m || (h.getMonth()+1 === m && h.getDate() < d)) a--;
  out.value = a < 0 ? '' : a + (a === 1 ? ' año' : ' años');
}
document.getElementById('selDes').addEventListener('change', updateResultado);
document.getElementById('selPot').addEventListener('change', updateResultado);
document.getElementById('fIngreso').addEventListener('input', updateAntiguedad);
document.querySelectorAll('.plan').forEach(box=>{
  const ini = box.querySelector('.f-ini'), fin = box.querySelector('.f-fin');
  const sync = ()=>{ fin.min = ini.value; };
  ini.addEventListener('change', sync); sync();
});
updateResultado();
updateAntiguedad();

let rec=null,chunks=[],blob=null;
document.getElementById('btnRec').onclick=async()=>{
  try{
    const st=await navigator.mediaDevices.getUserMedia({audio:true});
    rec=new MediaRecorder(st); chunks=[];
    rec.ondataavailable=e=>{if(e.data.size)chunks.push(e.data)};
    rec.onstop=()=>{blob=new Blob(chunks,{type:rec.mimeType||'audio/webm'});const a=document.getElementById('prevAudio');a.src=URL.createObjectURL(blob);a.style.display='block';st.getTracks().forEach(t=>t.stop())};
    rec.start(250);
    document.getElementById('btnRec').style.display='none';
    document.getElementById('btnStop').style.display='inline-block';
  }catch(e){alert('Sin acceso al microfono')}
};
document.getElementById('btnStop').onclick=()=>{
  if(rec&&rec.state!=='inactive')rec.stop();
  document.getElementById('btnRec').style.display='inline-block';
  document.getElementById('btnStop').style.display='none';
};
document.getElementById('formEval').addEventListener('submit',function(e){
  if(!blob)return;
  e.preventDefault();
  const fd=new FormData(this);
  fd.set('audio',new File([blob],'nota.webm',{type:blob.type||'audio/webm'}));
  fetch('?',{method:'POST',body:fd,credentials:'same-origin'}).then(()=>location='?p=equipo');
});
</script>
<?php } ?>

<?php elseif ($user['rol']==='rh'):
  $total=(int)(row("SELECT COUNT(*) AS n FROM empleados WHERE activo=1 AND (rol='' OR rol IS NULL) AND num NOT IN ('4820','9001')")['n']??0);
  $evals=(int)(row("SELECT COUNT(*) AS n FROM evaluaciones")['n']??0);
  $voces=(int)(row("SELECT COUNT(*) AS n FROM evaluaciones WHERE audio IS NOT NULL AND audio!=''")['n']??0);
  $cuadRows = rows("SELECT cuadrante, COUNT(*) AS n FROM evaluaciones GROUP BY cuadrante");
  $counts = [];
  foreach ($cuadRows as $c) $counts[$c['cuadrante']] = (int)$c['n'];
  $maxC = max(1, $counts ? max($counts) : 1);
  $faltan=rows("SELECT em.* FROM empleados em LEFT JOIN evaluaciones ev ON ev.colaborador_id=em.num WHERE em.activo=1 AND (em.rol='' OR em.rol IS NULL) AND em.num NOT IN ('4820','9001') AND ev.id IS NULL ORDER BY em.nombre");
  $det=rows("SELECT ev.*, em.nombre, em.puesto, em.jefe_directo, em.fecha_ingreso, em.antiguedad_ref FROM evaluaciones ev JOIN empleados em ON em.num=ev.colaborador_id ORDER BY ev.id DESC");
  $nots=rows("SELECT * FROM notificaciones WHERE para='9001' ORDER BY id DESC LIMIT 12");
  $orden = ['Talento','Fuerte Potencial','Buen Desempeño','Comprometido','Mantenedor','Eficiente','Enigma','Cuestionable','Riesgo'];
?>
  <div class="topbar">
    <div><img class="brand-logo" src="https://ninebox.galeno.info/img/Galeno-NineBox.svg" alt="Galeno Nine Box" onerror="this.outerHTML='<div class=&quot;logo&quot;>Galeno Nine Box · Mark 3</div>'" /><h1>Panel Recursos Humanos</h1></div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <a class="pill light" href="?p=exportar_excel">Exportar Excel</a>
      <form method="post" style="display:inline" onsubmit="return confirm('Esto borra evaluaciones, notificaciones y personal de prueba. ¿Continuar?')">
        <input type="hidden" name="accion" value="reiniciar" />
        <button type="submit" class="pill" style="border:none;cursor:pointer;background:#C03028">Reiniciar datos de prueba</button>
      </form>
      <a class="pill" href="?accion=logout">Salir</a>
    </div>
  </div>
  <div class="stats">
    <div class="stat"><div class="n"><?= $total ?></div><div class="l">Colaboradores</div></div>
    <div class="stat"><div class="n" style="color:#3A9B5C"><?= $evals ?></div><div class="l">Evaluadas</div></div>
    <div class="stat"><div class="n" style="color:#D94040"><?= max(0,$total-$evals) ?></div><div class="l">Pendientes</div></div>
    <div class="stat"><div class="n" style="color:#E07820"><?= $voces ?></div><div class="l">Notas de voz</div></div>
  </div>

  <div class="card">
    <h2>Rendimiento por cuadrante (tiempo real)</h2>
    <p class="muted" style="margin-bottom:10px">Se actualiza con cada evaluacion guardada</p>
    <?php if (!$counts): ?><p class="muted">Aun no hay evaluaciones. Importa personal y pide al supervisor evaluar.</p><?php endif; ?>
    <?php foreach ($orden as $name):
      $col = cuadrantes()[$name]['color'] ?? '#E07820';
      $n = (int)($counts[$name] ?? 0);
      $pct = $evals > 0 ? round($n / max($evals,1) * 100) : 0;
      $pctBar = $maxC > 0 ? round($n / $maxC * 100) : 0;
    ?>
      <div class="bar-row">
        <div class="bar-name"><?= h($name) ?></div>
        <div class="bar-track"><div class="bar-fill" style="width:<?= $pctBar ?>%;background:<?= h($col) ?>"></div></div>
        <strong style="min-width:48px"><?= $n ?> <span class="muted" style="font-weight:500">(<?= $pct ?>%)</span></strong>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="grid2">
    <div class="card">
      <h2>Resumen rapido</h2>
      <p class="muted">Evaluadas: <strong><?= $evals ?></strong> de <strong><?= $total ?></strong></p>
      <p class="muted">Pendientes: <strong style="color:#D94040"><?= max(0,$total-$evals) ?></strong></p>
      <p class="muted">Notas de voz: <strong style="color:#E07820"><?= $voces ?></strong></p>
      <?php if ($total>0): ?>
      <div class="bar-row" style="margin-top:12px">
        <div class="bar-name">Avance global</div>
        <div class="bar-track"><div class="bar-fill" style="width:<?= $total?round($evals/$total*100):0 ?>%;background:linear-gradient(90deg,#F09030,#3A9B5C)"></div></div>
        <strong><?= $total?round($evals/$total*100):0 ?>%</strong>
      </div>
      <?php endif; ?>
    </div>
    <div class="card">
      <h2>Importar personal</h2>
      <p class="muted" style="margin-bottom:8px">Excel (.xlsx) del cliente con sus encabezados, el mismo archivo en CSV, o CSV simple: numero;nombre;puesto;sede;area;jefe</p>
      <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="accion" value="importar" />
        <input type="file" name="archivo" accept=".xlsx,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv" required />
        <button class="btn">Importar Excel/CSV</button>
      </form>
      <h2 style="margin-top:16px">Notificaciones</h2>
      <?php foreach ($nots as $n): ?>
        <div class="notif"><strong><?= h($n['titulo']) ?></strong> — <?= h($n['mensaje']) ?><br><small class="muted"><?= h($n['fecha']) ?></small></div>
      <?php endforeach; ?>
      <?php if (!$nots): ?><p class="muted">Sin notificaciones.</p><?php endif; ?>
    </div>
  </div>

  <div class="card">
    <h2>Quien falta por evaluar</h2>
    <table>
      <tr><th>No.</th><th>Nombre</th><th>Puesto</th><th>Jefe</th><th></th></tr>
      <?php foreach ($faltan as $f): ?>
      <tr>
        <td><?= h($f['num']) ?></td><td><?= h($f['nombre']) ?></td><td><?= h($f['puesto']) ?></td><td><?= h($f['jefe_id']?:'—') ?></td>
        <td><?php if ($f['jefe_id']): ?>
          <form method="post" style="display:inline">
            <input type="hidden" name="accion" value="recordar" />
            <input type="hidden" name="sup" value="<?= h($f['jefe_id']) ?>" />
            <input type="hidden" name="quien" value="<?= h($f['nombre']) ?>" />
            <button type="submit" class="linklike">Recordar</button>
          </form>
        <?php endif; ?></td>
      </tr>
      <?php endforeach; ?>
      <?php if (!$faltan): ?><tr><td colspan="5" style="color:#3A9B5C;font-weight:700">Todo evaluado</td></tr><?php endif; ?>
    </table>
  </div>

  <div class="card">
    <h2>Detalle de evaluaciones</h2>
    <p class="muted" style="margin-bottom:10px">Escuchar abre el audio abajo, sin salir de la pagina</p>
    <div class="scroll"><table>
      <tr><th>Colaborador</th><th>Cuadrante</th><th>Desempeño / Potencial</th><th>Promotability / Readiness</th><th>Feedback y planes</th><th>Voz</th><th>Fecha</th></tr>
      <?php foreach ($det as $d): $auto = autoCampos($d); ?>
      <tr>
        <td><strong><?= h($d['nombre']) ?></strong><br><span class="muted"><?= h($d['colaborador_id']) ?><?= $d['jefe_directo'] ? ' · Jefe: '.h($d['jefe_directo']) : '' ?><?= antiguedad($d)!=='' ? ' · '.h(antiguedad($d)) : '' ?></span></td>
        <td><?= h($d['cuadrante']) ?></td>
        <td><?= NIVELES[desempenoDe($d)] ?? '—' ?> / <?= NIVELES[(int)$d['potencial']] ?? '—' ?></td>
        <td><?= h($auto['promotability']) ?><br><span class="muted"><?= h($auto['readiness']) ?></span></td>
        <td><details><summary class="linklike">Ver</summary>
          <p><?= h($auto['feedback']) ?></p>
          <?php foreach (PLANES as $i=>$t): ?>
          <p style="margin-top:6px"><strong><?= h($t) ?></strong> <span class="muted"><?= h(fechaMX($d["plan{$i}_inicio"])) ?> – <?= h(fechaMX($d["plan{$i}_fin"])) ?></span><br><?= nl2br(h($d["plan{$i}_texto"] ?: 'Sin registro')) ?></p>
          <?php endforeach; ?>
        </details></td>
        <td><?= $d['audio'] ? '<a class="linklike" href="?p=rh&play='.h($d['colaborador_id']).'#audioPanel">Escuchar</a>' : '—' ?></td>
        <td><?= h($d['fecha']) ?></td>
      </tr>
      <?php endforeach; ?>
      <?php if (!$det): ?><tr><td colspan="7">Sin datos</td></tr><?php endif; ?>
    </table></div>
    <?php if ($play): echo renderAudioPanel($play); endif; ?>
  </div>

<?php else:
  $total=(int)(row("SELECT COUNT(*) AS n FROM empleados WHERE jefe_id=? AND activo=1",[$user['num']])['n']??0);
  $evals=(int)(row("SELECT COUNT(*) AS n FROM evaluaciones ev JOIN empleados em ON em.num=ev.colaborador_id WHERE em.jefe_id=? AND em.activo=1",[$user['num']])['n']??0);
  $prog=$total?round($evals/$total*100):0;
  $equipo=rows("SELECT * FROM empleados WHERE jefe_id=? AND activo=1 ORDER BY nombre",[$user['num']]);
  $nots=rows("SELECT * FROM notificaciones WHERE para=? ORDER BY id DESC LIMIT 10",[$user['num']]);
  $cuadRows=rows("SELECT ev.cuadrante, COUNT(*) AS n FROM evaluaciones ev JOIN empleados em ON em.num=ev.colaborador_id WHERE em.jefe_id=? GROUP BY ev.cuadrante",[$user['num']]);
  $counts=[]; foreach($cuadRows as $c) $counts[$c['cuadrante']]=(int)$c['n'];
?>
  <div class="topbar">
    <div><img class="brand-logo" src="https://ninebox.galeno.info/img/Galeno-NineBox.svg" alt="Galeno Nine Box" onerror="this.outerHTML='<div class=&quot;logo&quot;>Galeno Nine Box · Mark 3</div>'" /><h1>Panel del evaluador</h1><p class="sub"><?= h($user['nombre']) ?></p></div>
    <a class="pill" href="?accion=logout">Salir</a>
  </div>
  <div class="stats">
    <div class="stat"><div class="n"><?= $total ?></div><div class="l">Equipo</div></div>
    <div class="stat"><div class="n" style="color:#3A9B5C"><?= $evals ?></div><div class="l">Evaluados</div></div>
    <div class="stat"><div class="n" style="color:#D94040"><?= $total-$evals ?></div><div class="l">Pendientes</div></div>
    <div class="stat"><div class="n" style="color:#E07820"><?= $prog ?>%</div><div class="l">Progreso</div></div>
  </div>

  <?php if ($evals > 0): ?>
  <div class="card">
    <h2>Matriz de tu equipo</h2>
    <?= renderMatrix($counts) ?>
  </div>
  <?php endif; ?>

  <?php if ($nots): ?>
  <div class="card">
    <h2>Notificaciones</h2>
    <?php foreach ($nots as $n): ?><div class="notif"><strong><?= h($n['titulo']) ?></strong> — <?= h($n['mensaje']) ?><br><small class="muted"><?= h($n['fecha']) ?></small></div><?php endforeach; ?>
  </div>
  <?php endif; ?>

  <div class="card">
    <h2>Equipo a cargo</h2>
    <table>
      <tr><th>No.</th><th>Nombre</th><th>Puesto</th><th>Estado</th><th>Accion</th></tr>
      <?php foreach ($equipo as $e):
        $ev=row("SELECT * FROM evaluaciones WHERE colaborador_id=? ORDER BY id DESC",[$e['num']]); ?>
      <tr>
        <td><?= h($e['num']) ?></td>
        <td><?= h($e['nombre']) ?></td>
        <td><?= h($e['puesto']) ?></td>
        <td><span class="tag <?= $ev?'t-eval':'t-pend' ?>"><?= $ev?'EVALUADO':'PENDIENTE' ?></span></td>
        <td>
          <a class="linklike" href="?p=evaluar&id=<?= h($e['num']) ?>"><?= $ev?'Editar':'Iniciar' ?> →</a>
          <?php if ($ev && $ev['audio']): ?> · <a class="linklike" href="?p=equipo&play=<?= h($e['num']) ?>#audioPanel">Escuchar</a><?php endif; ?>
        </td>
      </tr>
      <?php endforeach; ?>
      <?php if (!$equipo): ?><tr><td colspan="5" class="muted">Sin colaboradores. RH importa CSV con jefe=<?= h($user['num']) ?></td></tr><?php endif; ?>
    </table>
    <?php if ($play): echo renderAudioPanel($play); endif; ?>
  </div>

  <div class="card">
    <h2>Cierre del ciclo</h2>
    <p style="margin-bottom:10px"><?= $evals ?> / <?= $total ?> evaluados · <?= $prog ?>%</p>
    <form method="post">
      <input type="hidden" name="accion" value="enviar_rh" />
      <button class="btn" <?= ($evals<$total||$total==0)?'style="opacity:.5" onclick="alert(\'Completa el 100% del equipo\');return false"':'' ?>>Enviar a Recursos Humanos</button>
    </form>
  </div>
<?php endif; ?>
</div>
<script>
(function(){var K='galenoNineBoxMark2.theme',t='dark';try{t=localStorage.getItem(K)||'dark';}catch(e){}
function apply(x){document.documentElement.setAttribute('data-theme',x);var b=document.getElementById('themeToggle');if(b)b.textContent=x==='dark'?'☾':'☀';try{localStorage.setItem(K,x);}catch(e){}}
apply(t);var b=document.getElementById('themeToggle');if(b)b.onclick=function(){apply(document.documentElement.getAttribute('data-theme')==='dark'?'light':'dark');};})();
</script>
</body>
</html>
