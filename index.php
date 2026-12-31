<?php
require 'db.php';

$hoy = date('Y-m-d');
$modulosFijos = ['Source-to-Pay', 'Altas & Homologación', 'Maquila & Terceros', 'Spend & Supply Chain'];
$areasDisponibles = $pdo->query("SELECT DISTINCT responsable_area FROM operaciones_s2p ORDER BY responsable_area ASC")->fetchAll(PDO::FETCH_COLUMN);

$moduloFiltro = $_GET['modulo'] ?? 'Todos';
$areaFiltro = $_GET['area'] ?? 'Todas';
$soloBloqueados = isset($_GET['alertas']) && $_GET['alertas'] === '1';

// Construir consulta combinada (Módulo + Área)
$condiciones = [];
$params = [];

if ($moduloFiltro !== 'Todos') {
    $condiciones[] = "modulo = ?";
    $params[] = $moduloFiltro;
}
if ($areaFiltro !== 'Todas') {
    $condiciones[] = "responsable_area = ?";
    $params[] = $areaFiltro;
}

$sql = "SELECT * FROM operaciones_s2p";
if (!empty($condiciones)) {
    $sql .= " WHERE " . implode(" AND ", $condiciones);
}
$sql .= " ORDER BY fecha DESC, id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$opsRaw = $stmt->fetchAll(PDO::FETCH_ASSOC);

$spendTotal = 0;
$ahorroTotal = 0;
$montoBloqueado = 0;
$countBloqueados = 0;
$countCumplePol = 0;

$spendPorProveedor = [];
$conteoEstados = [];

foreach ($opsRaw as $op) {
    $sp = floatval($op['monto_spend']);
    $ah = floatval($op['ahorro_potencial']);
    $st = $op['estado_s2p'];
    $esAlerta = in_array($st, ['Factura Bloqueada', 'Desviación Política', 'Alerta Compliance', 'Alta en Revisión']);

    $spendTotal += $sp;
    $ahorroTotal += $ah;
    if (intval($op['cumple_politica']) === 1) $countCumplePol++;

    if ($esAlerta) {
        $countBloqueados++;
        $montoBloqueado += $sp;
    }

    $pr = $op['proveedor'];
    if (!isset($spendPorProveedor[$pr])) $spendPorProveedor[$pr] = 0;
    $spendPorProveedor[$pr] += $sp;

    if (!isset($conteoEstados[$st])) $conteoEstados[$st] = 0;
    $conteoEstados[$st]++;
}

$pctCompliance = count($opsRaw) > 0 ? ($countCumplePol / count($opsRaw)) * 100 : 100;
$pctAhorro = $spendTotal > 0 ? ($ahorroTotal / $spendTotal) * 100 : 0;

// Top 6 Proveedores por Spend
arsort($spendPorProveedor);
$topProv = array_slice($spendPorProveedor, 0, 6, true);
$labelsProv = json_encode(array_keys($topProv));
$dataProv = json_encode(array_map(fn($x) => round($x, 2), array_values($topProv)));

// Donut Estados S2P
$labelsEstados = json_encode(array_keys($conteoEstados));
$dataEstados = json_encode(array_values($conteoEstados));

if ($soloBloqueados) {
    $opsTabla = array_filter($opsRaw, fn($x) => in_array($x['estado_s2p'], ['Factura Bloqueada', 'Desviación Política', 'Alerta Compliance', 'Alta en Revisión']));
} else {
    $opsTabla = $opsRaw;
}

// Helper para construir URL conservando filtros activos
function buildFilterUrl($overrides = []) {
    global $moduloFiltro, $areaFiltro, $soloBloqueados;
    $q = [
        'modulo' => $overrides['modulo'] ?? $moduloFiltro,
        'area' => $overrides['area'] ?? $areaFiltro,
    ];
    $alertas = $overrides['alertas'] ?? ($soloBloqueados ? '1' : '0');
    if ($alertas === '1') {
        $q['alertas'] = '1';
    }
    return '?' . http_build_query($q);
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Procurement & Source-to-Pay Command Center | SAP & BI</title>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        :root {
            --bg-base: #060913;
            --bg-surface: rgba(15, 23, 42, 0.80);
            --border-glass: rgba(148, 163, 184, 0.14);
            --border-glow: rgba(56, 189, 248, 0.35);
            --text-primary: #f8fafc;
            --text-secondary: #94a3b8;
            --blue: #3b82f6;
            --cyan: #22d3ee;
            --emerald: #10b981;
            --amber: #f59e0b;
            --rose: #f43f5e;
            --violet: #8b5cf6;
        }
        * { box-sizing: border-box; }
        body {
            font-family: 'Inter', system-ui, -apple-system, sans-serif;
            background:
                radial-gradient(ellipse 80% 50% at 15% -10%, rgba(56, 189, 248, 0.14), transparent),
                radial-gradient(ellipse 60% 45% at 85% 0%, rgba(16, 185, 129, 0.10), transparent),
                var(--bg-base);
            color: var(--text-primary);
            margin: 0;
            padding: 26px;
            min-height: 100vh;
        }
        .container { max-width: 1380px; margin: 0 auto; }

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 16px;
            margin-bottom: 20px;
        }
        .brand-wrap { display: flex; align-items: center; gap: 14px; }
        .brand-icon {
            width: 46px; height: 46px;
            border-radius: 12px;
            background: linear-gradient(135deg, rgba(59,130,246,0.25), rgba(16,185,129,0.2));
            border: 1px solid var(--border-glow);
            display: flex; align-items: center; justify-content: center;
            font-size: 1.4rem;
            box-shadow: 0 0 20px rgba(56, 189, 248, 0.15);
        }
        .brand h1 {
            margin: 0;
            font-size: 1.58rem;
            font-weight: 800;
            letter-spacing: -0.025em;
            background: linear-gradient(90deg, #ffffff 20%, #38bdf8 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        .brand p { margin: 3px 0 0 0; color: var(--text-secondary); font-size: 0.87rem; }

        .actions-bar { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
        .btn {
            padding: 9px 15px;
            border-radius: 9px;
            font-size: 0.84rem;
            font-weight: 600;
            cursor: pointer;
            border: 1px solid var(--border-glass);
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 7px;
            backdrop-filter: blur(10px);
            transition: all 0.18s ease;
        }
        .btn-primary {
            background: linear-gradient(135deg, #2563eb, #0284c7);
            color: #fff;
            border-color: rgba(56, 189, 248, 0.4);
            box-shadow: 0 4px 14px rgba(37, 99, 235, 0.3);
        }
        .btn-primary:hover { transform: translateY(-1px); box-shadow: 0 6px 20px rgba(37, 99, 235, 0.45); }
        .btn-glass { background: var(--bg-surface); color: var(--text-primary); }
        .btn-glass:hover { border-color: rgba(148, 163, 184, 0.35); background: rgba(30, 41, 59, 0.85); }

        /* Segment Bar: Flujos + Filtro por Área */
        .segment-wrapper {
            background: var(--bg-surface);
            backdrop-filter: blur(12px);
            border: 1px solid var(--border-glass);
            border-radius: 14px;
            padding: 14px 18px;
            margin-bottom: 22px;
            display: flex;
            flex-direction: column;
            gap: 12px;
        }
        .segment-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
        }
        .filter-group-label {
            font-size: 0.74rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--text-secondary);
            font-weight: 700;
            margin-right: 4px;
        }
        .filter-pills { display: flex; gap: 7px; flex-wrap: wrap; align-items: center; }
        .pill {
            padding: 6px 13px;
            border-radius: 999px;
            font-size: 0.80rem;
            font-weight: 600;
            text-decoration: none;
            color: var(--text-secondary);
            background: rgba(6, 9, 19, 0.65);
            border: 1px solid var(--border-glass);
            transition: all 0.15s ease;
        }
        .pill:hover { color: #fff; border-color: rgba(148, 163, 184, 0.35); }
        .pill.active {
            background: rgba(34, 211, 238, 0.16);
            color: var(--cyan);
            border-color: rgba(34, 211, 238, 0.45);
        }
        .pill-area.active {
            background: rgba(139, 92, 246, 0.18);
            color: #c4b5fd;
            border-color: rgba(139, 92, 246, 0.45);
        }
        .pill-alert.active {
            background: rgba(244, 63, 94, 0.18);
            color: #fb7185;
            border-color: rgba(244, 63, 94, 0.5);
        }
        .live-pill {
            font-size: 0.75rem;
            color: var(--emerald);
            background: rgba(16, 185, 129, 0.1);
            border: 1px solid rgba(16, 185, 129, 0.25);
            padding: 5px 12px;
            border-radius: 999px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-weight: 600;
        }
        .dot-live { width: 7px; height: 7px; border-radius: 50%; background: var(--emerald); box-shadow: 0 0 8px var(--emerald); }

        .csv-drawer {
            background: var(--bg-surface);
            backdrop-filter: blur(14px);
            border: 1px solid var(--border-glow);
            border-radius: 14px;
            padding: 18px;
            margin-bottom: 22px;
            display: none;
        }
        .csv-drawer.open { display: block; }
        .csv-grid { display: flex; gap: 14px; align-items: center; flex-wrap: wrap; margin-top: 10px; }

        /* 4 KPI Cards */
        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(235px, 1fr));
            gap: 16px;
            margin-bottom: 22px;
        }
        .kpi-card {
            background: var(--bg-surface);
            backdrop-filter: blur(12px);
            border: 1px solid var(--border-glass);
            border-radius: 14px;
            padding: 18px 20px;
            position: relative;
            overflow: hidden;
        }
        .kpi-card::after {
            content: '';
            position: absolute;
            top: 0; left: 0; right: 0; height: 3px;
            background: linear-gradient(90deg, var(--blue), var(--cyan));
        }
        .kpi-head { display: flex; justify-content: space-between; align-items: center; font-size: 0.78rem; color: var(--text-secondary); font-weight: 600; }
        .kpi-val { font-size: 1.8rem; font-weight: 800; margin: 8px 0 6px 0; font-variant-numeric: tabular-nums; }
        .kpi-foot { font-size: 0.76rem; color: var(--text-secondary); }

        /* Charts Grid */
        .charts-grid {
            display: grid;
            grid-template-columns: 1.55fr 1fr;
            gap: 18px;
            margin-bottom: 22px;
        }
        @media (max-width: 960px) { .charts-grid { grid-template-columns: 1fr; } }

        /* Bottom Grid */
        .bottom-grid {
            display: grid;
            grid-template-columns: 340px 1fr;
            gap: 18px;
        }
        @media (max-width: 1024px) { .bottom-grid { grid-template-columns: 1fr; } }

        .card {
            background: var(--bg-surface);
            backdrop-filter: blur(12px);
            border: 1px solid var(--border-glass);
            border-radius: 14px;
            padding: 20px;
        }
        .card-title {
            font-size: 0.96rem;
            font-weight: 700;
            margin: 0 0 16px 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        /* Forms */
        input, select, textarea {
            width: 100%;
            padding: 9px 11px;
            background: rgba(6, 9, 19, 0.75);
            border: 1px solid var(--border-glass);
            border-radius: 8px;
            color: var(--text-primary);
            font-size: 0.84rem;
            margin-bottom: 9px;
            font-family: inherit;
        }
        input:focus, select:focus, textarea:focus { outline: none; border-color: var(--cyan); }
        .row-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }

        /* Table */
        table { width: 100%; border-collapse: collapse; font-size: 0.83rem; }
        th, td { padding: 11px 10px; text-align: left; border-bottom: 1px solid var(--border-glass); vertical-align: top; }
        th { color: var(--text-secondary); font-size: 0.73rem; text-transform: uppercase; font-weight: 700; letter-spacing: 0.04em; }
        tr:hover td { background: rgba(30, 41, 59, 0.35); }
        .num { text-align: right; font-variant-numeric: tabular-nums; }
        .badge { padding: 3px 9px; border-radius: 999px; font-size: 0.72rem; font-weight: 700; display: inline-block; white-space: nowrap; }
        .b-ok { background: rgba(16, 185, 129, 0.15); color: #34d399; }
        .b-info { background: rgba(56, 189, 248, 0.15); color: #38bdf8; }
        .b-warn { background: rgba(245, 158, 11, 0.16); color: #fbbf24; }
        .b-err { background: rgba(244, 63, 94, 0.18); color: #fb7185; }
        .mod-tag { font-size: 0.71rem; color: var(--cyan); font-weight: 700; text-transform: uppercase; letter-spacing: 0.03em; }
        .area-badge {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 6px;
            background: rgba(139, 92, 246, 0.14);
            border: 1px solid rgba(139, 92, 246, 0.28);
            color: #ddd6fe;
            font-size: 0.74rem;
            font-weight: 600;
        }

        .action-btns { display: flex; gap: 4px; align-items: center; }
        .btn-icon {
            background: rgba(30, 41, 59, 0.7);
            border: 1px solid var(--border-glass);
            color: var(--text-secondary);
            cursor: pointer;
            font-size: 0.78rem;
            padding: 4px 7px;
            border-radius: 6px;
        }
        .btn-icon.check:hover { color: var(--emerald); border-color: var(--emerald); }
        .btn-icon.del:hover { color: var(--rose); border-color: var(--rose); }
    </style>
</head>
<body>
<div class="container">
    <!-- Top Bar -->
    <div class="topbar">
        <div class="brand-wrap">
            <div class="brand-icon">⚙️</div>
            <div class="brand">
                <h1>Procurement & Source-to-Pay Command Center</h1>
                <p>Gestión operativa S2P (SAP), maquila y terceros en almacén, análisis de Spend y mejora continua en cluster</p>
            </div>
        </div>
        <div class="actions-bar">
            <button type="button" class="btn btn-primary" onclick="document.getElementById('csvDrawer').classList.toggle('open')">
                ⬆ Importar SAP / CSV
            </button>
            <a href="acciones.php?accion=exportar_csv" class="btn btn-glass">⬇ Exportar Reporte BI</a>
            <form action="acciones.php" method="POST" style="margin:0;">
                <input type="hidden" name="accion" value="restaurar_ejemplo">
                <button type="submit" class="btn btn-glass">↻ Demo</button>
            </form>
        </div>
    </div>

    <!-- CSV Drawer -->
    <div id="csvDrawer" class="csv-drawer">
        <div style="display:flex; justify-content:space-between; align-items:center;">
            <strong>📂 Cargar extracción operativa de SAP / Excel (CSV)</strong>
            <a href="ejemplo_procurement_s2p.csv" download style="color:var(--cyan); font-size:0.82rem; text-decoration:none;">Descargar plantilla CSV</a>
        </div>
        <p style="font-size:0.79rem; color:var(--text-secondary); margin:6px 0 10px 0;">
            Columnas: <code>Doc_SAP, Modulo, Proveedor, Categoria, Detalle, Monto_Spend, Ahorro_Potencial, Cumple_Politica(1/0), Estado_S2P, Responsable_Area, Fecha</code>
        </p>
        <form action="acciones.php" method="POST" enctype="multipart/form-data" class="csv-grid">
            <input type="hidden" name="accion" value="subir_csv">
            <input type="file" name="archivo_csv" accept=".csv" required style="width:auto; margin:0; flex:1; min-width:220px;">
            <label style="display:flex; align-items:center; gap:6px; font-size:0.82rem; color:var(--text-secondary); cursor:pointer;">
                <input type="checkbox" name="reemplazar_datos" checked style="width:auto; margin:0;">
                Reemplazar corte actual
            </label>
            <button type="submit" class="btn btn-primary">Procesar en Tablero</button>
        </form>
    </div>

    <!-- Segment Bar Combinado: Flujo Operativo + Área Cluster -->
    <div class="segment-wrapper">
        <div class="segment-row">
            <div class="filter-pills">
                <span class="filter-group-label">Flujo S2P:</span>
                <a href="<?= buildFilterUrl(['modulo' => 'Todos', 'alertas' => '0']) ?>" class="pill <?= ($moduloFiltro === 'Todos' && !$soloBloqueados) ? 'active' : '' ?>">🌐 Vista General</a>
                <?php foreach ($modulosFijos as $mod): ?>
                    <a href="<?= buildFilterUrl(['modulo' => $mod, 'alertas' => '0']) ?>" class="pill <?= ($moduloFiltro === $mod && !$soloBloqueados) ? 'active' : '' ?>">
                        <?= htmlspecialchars($mod) ?>
                    </a>
                <?php endforeach; ?>
                <a href="<?= buildFilterUrl(['alertas' => $soloBloqueados ? '0' : '1']) ?>" class="pill pill-alert <?= $soloBloqueados ? 'active' : '' ?>">
                    🚨 Bloqueos & Alertas (<?= $countBloqueados ?>)
                </a>
            </div>
            <div class="live-pill">
                <span class="dot-live"></span> SAP + Power BI Sync • Cluster Ops
            </div>
        </div>

        <div class="segment-row" style="border-top: 1px solid var(--border-glass); padding-top: 10px;">
            <div class="filter-pills">
                <span class="filter-group-label">Área / Equipo Cluster:</span>
                <a href="<?= buildFilterUrl(['area' => 'Todas']) ?>" class="pill pill-area <?= $areaFiltro === 'Todas' ? 'active' : '' ?>">Todas las áreas</a>
                <?php foreach ($areasDisponibles as $ar): ?>
                    <a href="<?= buildFilterUrl(['area' => $ar]) ?>" class="pill pill-area <?= $areaFiltro === $ar ? 'active' : '' ?>">
                        <?= htmlspecialchars($ar) ?>
                    </a>
                <?php endforeach; ?>
                <?php if ($moduloFiltro !== 'Todos' || $areaFiltro !== 'Todas' || $soloBloqueados): ?>
                    <a href="index.php" style="color:var(--cyan); font-size:0.79rem; text-decoration:none; margin-left:6px;">✕ Limpiar filtros</a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- 4 KPIs -->
    <div class="kpi-grid">
        <div class="kpi-card">
            <div class="kpi-head"><span>Spend Bajo Gestión</span><span>💼</span></div>
            <div class="kpi-val">$<?= number_format($spendTotal, 2) ?></div>
            <div class="kpi-foot"><?= count($opsRaw) ?> operaciones en vista actual</div>
        </div>

        <div class="kpi-card">
            <div class="kpi-head"><span>Ahorro & Eficiencia Identificada</span><span>📈</span></div>
            <div class="kpi-val" style="color:var(--emerald);">$<?= number_format($ahorroTotal, 2) ?></div>
            <div class="kpi-foot"><?= number_format($pctAhorro, 1) ?>% optimización sobre Spend</div>
        </div>

        <div class="kpi-card">
            <div class="kpi-head"><span>Facturas Bloqueadas / Pendientes</span><span>⛔</span></div>
            <div class="kpi-val" style="color: <?= $countBloqueados > 0 ? 'var(--rose)' : 'var(--emerald)' ?>;">
                $<?= number_format($montoBloqueado, 0) ?>
            </div>
            <div class="kpi-foot"><?= $countBloqueados ?> gestiones requieren desbloqueo</div>
        </div>

        <div class="kpi-card">
            <div class="kpi-head"><span>Adherencia Políticas Procurement</span><span>🛡️</span></div>
            <div class="kpi-val" style="color: <?= $pctCompliance >= 85 ? 'var(--cyan)' : 'var(--amber)' ?>;">
                <?= number_format($pctCompliance, 1) ?>%
            </div>
            <div class="kpi-foot"><?= $countCumplePol ?> de <?= count($opsRaw) ?> sin desviación</div>
        </div>
    </div>

    <!-- Charts Grid -->
    <div class="charts-grid">
        <div class="card">
            <h3 class="card-title">Top Proveedores por Spend Gestionado ($)</h3>
            <canvas id="spendChart" height="125"></canvas>
        </div>
        <div class="card">
            <h3 class="card-title">Pulso Operativo Source-to-Pay & Maquila</h3>
            <canvas id="statusChart" height="175"></canvas>
        </div>
    </div>

    <!-- Bottom Grid -->
    <div class="bottom-grid">
        <div class="card">
            <h3 class="card-title">➕ Registrar Gestión Operativa</h3>
            <form action="acciones.php" method="POST">
                <input type="hidden" name="accion" value="agregar_manual">
                <div class="row-2">
                    <input type="text" name="doc_sap" placeholder="Doc SAP (OC-45008930)" required>
                    <select name="modulo">
                        <?php foreach ($modulosFijos as $mod): ?>
                            <option value="<?= $mod ?>"><?= $mod ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <input type="text" name="proveedor" placeholder="Proveedor / Tercero" required>
                <div class="row-2">
                    <input type="text" name="categoria" placeholder="Categoría (Empaque, 3PL)" required>
                    <select name="responsable_area">
                        <option value="Procurement Local">Área: Procurement Local</option>
                        <option value="Finanzas & AP">Área: Finanzas & AP</option>
                        <option value="Operaciones Almacén">Área: Operaciones Almacén</option>
                        <option value="Logística & EHS">Área: Logística & EHS</option>
                        <option value="Supply Chain & BI">Área: Supply Chain & BI</option>
                        <option value="Cluster Regional">Área: Cluster Regional</option>
                    </select>
                </div>
                <textarea name="detalle" rows="2" placeholder="Descripción de gestión, bloqueo MIRO/MIGO, maquila o iniciativa..." required></textarea>
                <div class="row-2">
                    <input type="number" step="0.01" name="monto_spend" placeholder="Spend ($)" required>
                    <input type="number" step="0.01" name="ahorro_potencial" placeholder="Ahorro ($)" value="0">
                </div>
                <div class="row-2">
                    <select name="estado_s2p">
                        <option value="Liberada a Pago">Liberada a Pago</option>
                        <option value="Factura Bloqueada">Factura Bloqueada</option>
                        <option value="Alta en Revisión">Alta en Revisión</option>
                        <option value="Homologado">Homologado</option>
                        <option value="En Ejecución SLA">En Ejecución SLA</option>
                        <option value="Iniciativa Activa">Iniciativa Activa</option>
                        <option value="Desviación Política">Desviación Política</option>
                    </select>
                    <select name="cumple_politica">
                        <option value="1">Cumple Política: SÍ</option>
                        <option value="0">Desviación Política: NO</option>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary" style="width:100%; justify-content:center;">Guardar en Bitácora</button>
            </form>
        </div>

        <div class="card">
            <h3 class="card-title">
                <span>Bitácora Diaria de Operaciones (Procurement, S2P, Maquila & Cluster)</span>
                <span style="font-size:0.78rem; color:var(--text-secondary); font-weight:500;"><?= count($opsTabla) ?> registros</span>
            </h3>
            <div style="overflow-x:auto;">
                <table>
                    <thead>
                        <tr>
                            <th>Doc / Flujo</th>
                            <th>Proveedor & Gestión</th>
                            <th class="num">Spend</th>
                            <th class="num">Ahorro</th>
                            <th>Estado</th>
                            <th>Área Cluster</th>
                            <th>Acción</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($opsTabla)): ?>
                            <tr><td colspan="7" style="text-align:center; color:var(--text-secondary);">No hay registros que coincidan con los filtros seleccionados.</td></tr>
                        <?php else: ?>
                            <?php foreach ($opsTabla as $op): 
                                $st = $op['estado_s2p'];
                                $bClass = match($st) {
                                    'Liberada a Pago', 'Homologado' => 'b-ok',
                                    'En Ejecución SLA', 'Iniciativa Activa' => 'b-info',
                                    'Alta en Revisión' => 'b-warn',
                                    default => 'b-err'
                                };
                                $esPendiente = in_array($st, ['Factura Bloqueada', 'Desviación Política', 'Alerta Compliance', 'Alta en Revisión']);
                            ?>
                            <tr>
                                <td style="white-space:nowrap;">
                                    <strong><?= htmlspecialchars($op['doc_sap']) ?></strong>
                                    <div class="mod-tag"><?= htmlspecialchars($op['modulo']) ?></div>
                                </td>
                                <td>
                                    <div style="font-weight:700;"><?= htmlspecialchars($op['proveedor']) ?> <span style="font-weight:400; color:var(--text-secondary);">• <?= htmlspecialchars($op['categoria']) ?></span></div>
                                    <div style="font-size:0.78rem; color:var(--text-secondary); margin-top:2px;"><?= htmlspecialchars($op['detalle']) ?></div>
                                </td>
                                <td class="num" style="font-weight:700;">$<?= number_format($op['monto_spend'], 0) ?></td>
                                <td class="num" style="color: <?= $op['ahorro_potencial'] > 0 ? 'var(--emerald)' : 'var(--text-secondary)' ?>; font-weight:600;">
                                    <?= $op['ahorro_potencial'] > 0 ? '+$' . number_format($op['ahorro_potencial'], 0) : '-' ?>
                                </td>
                                <td><span class="badge <?= $bClass ?>"><?= htmlspecialchars($st) ?></span></td>
                                <td style="white-space:nowrap;"><span class="area-badge"><?= htmlspecialchars($op['responsable_area']) ?></span></td>
                                <td>
                                    <div class="action-btns">
                                        <?php if ($esPendiente): ?>
                                        <form action="acciones.php" method="POST" style="margin:0;">
                                            <input type="hidden" name="accion" value="resolver_id">
                                            <input type="hidden" name="id" value="<?= $op['id'] ?>">
                                            <button type="submit" class="btn-icon check" title="Desbloquear / Aprobar">✔</button>
                                        </form>
                                        <?php endif; ?>
                                        <form action="acciones.php" method="POST" style="margin:0;">
                                            <input type="hidden" name="accion" value="eliminar_id">
                                            <input type="hidden" name="id" value="<?= $op['id'] ?>">
                                            <button type="submit" class="btn-icon del" title="Eliminar">✕</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
// Horizontal Bar Chart: Top Proveedores por Spend
new Chart(document.getElementById('spendChart'), {
    type: 'bar',
    data: {
        labels: <?= $labelsProv ?>,
        datasets: [{
            label: 'Spend Gestionado ($)',
            data: <?= $dataProv ?>,
            backgroundColor: '#38bdf8',
            borderRadius: 5
        }]
    },
    options: {
        indexAxis: 'y',
        responsive: true,
        plugins: { legend: { display: false } },
        scales: {
            x: { ticks: { color: '#94a3b8' }, grid: { color: 'rgba(148,163,184,0.08)' }, beginAtZero: true },
            y: { ticks: { color: '#cbd5e1', font: { size: 11 } }, grid: { display: false } }
        }
    }
});

// Doughnut Chart: Estados S2P & Operaciones
new Chart(document.getElementById('statusChart'), {
    type: 'doughnut',
    data: {
        labels: <?= $labelsEstados ?>,
        datasets: [{
            data: <?= $dataEstados ?>,
            backgroundColor: ['#10b981', '#38bdf8', '#f43f5e', '#f59e0b', '#8b5cf6', '#06b6d4'],
            borderColor: '#0f172a',
            borderWidth: 3
        }]
    },
    options: {
        responsive: true,
        cutout: '66%',
        plugins: {
            legend: {
                position: 'bottom',
                labels: { color: '#cbd5e1', padding: 12, usePointStyle: true, font: { size: 11 } }
            }
        }
    }
});
</script>
</body>
</html>
