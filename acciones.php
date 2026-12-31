<?php
require 'db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'subir_csv' && isset($_FILES['archivo_csv']) && $_FILES['archivo_csv']['error'] === UPLOAD_ERR_OK) {
        $tmpName = $_FILES['archivo_csv']['tmp_name'];
        $reemplazar = isset($_POST['reemplazar_datos']);

        if (($handle = fopen($tmpName, 'r')) !== false) {
            $primeraLinea = fgets($handle);
            $delimitador = (substr_count($primeraLinea, ';') > substr_count($primeraLinea, ',')) ? ';' : ',';
            rewind($handle);

            fgetcsv($handle, 1000, $delimitador);

            if ($reemplazar) {
                $pdo->exec("DELETE FROM operaciones_s2p");
            }

            $stmt = $pdo->prepare("INSERT INTO operaciones_s2p (doc_sap, modulo, proveedor, categoria, detalle, monto_spend, ahorro_potencial, cumple_politica, estado_s2p, responsable_area, fecha) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $pdo->beginTransaction();

            while (($data = fgetcsv($handle, 1000, $delimitador)) !== false) {
                if (count($data) >= 10 && !empty(trim($data[0]))) {
                    $doc = trim($data[0]);
                    $mod = trim($data[1]);
                    $prov = trim($data[2]);
                    $cat = trim($data[3]);
                    $det = trim($data[4]);
                    $spend = floatval(str_replace(['$', ','], '', $data[5]));
                    $ahorro = floatval(str_replace(['$', ','], '', $data[6]));
                    $cumple = (intval($data[7]) === 1 || strtolower(trim($data[7])) === 'si') ? 1 : 0;
                    $estado = trim($data[8]);
                    $resp = trim($data[9]);
                    $fecha = isset($data[10]) && !empty(trim($data[10])) ? trim($data[10]) : date('Y-m-d');

                    $stmt->execute([$doc, $mod, $prov, $cat, $det, $spend, $ahorro, $cumple, $estado, $resp, $fecha]);
                }
            }
            $pdo->commit();
            fclose($handle);
        }
    }

    if ($accion === 'agregar_manual') {
        $doc = trim($_POST['doc_sap'] ?? '');
        $mod = trim($_POST['modulo'] ?? 'Source-to-Pay');
        $prov = trim($_POST['proveedor'] ?? '');
        $cat = trim($_POST['categoria'] ?? '');
        $det = trim($_POST['detalle'] ?? '');
        $spend = floatval($_POST['monto_spend'] ?? 0);
        $ahorro = floatval($_POST['ahorro_potencial'] ?? 0);
        $cumple = intval($_POST['cumple_politica'] ?? 1);
        $estado = trim($_POST['estado_s2p'] ?? 'En Ejecución SLA');
        $resp = trim($_POST['responsable_area'] ?? 'Procurement Local');
        $fecha = trim($_POST['fecha'] ?? date('Y-m-d'));

        if ($doc && $prov && $det) {
            $stmt = $pdo->prepare("INSERT INTO operaciones_s2p (doc_sap, modulo, proveedor, categoria, detalle, monto_spend, ahorro_potencial, cumple_politica, estado_s2p, responsable_area, fecha) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$doc, $mod, $prov, $cat, $det, $spend, $ahorro, $cumple, $estado, $resp, $fecha]);
        }
    }

    if ($accion === 'resolver_id') {
        $id = intval($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = $pdo->prepare("UPDATE operaciones_s2p SET estado_s2p = 'Liberada a Pago', cumple_politica = 1 WHERE id = ?");
            $stmt->execute([$id]);
        }
    }

    if ($accion === 'eliminar_id') {
        $id = intval($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = $pdo->prepare("DELETE FROM operaciones_s2p WHERE id = ?");
            $stmt->execute([$id]);
        }
    }

    if ($accion === 'restaurar_ejemplo') {
        $pdo->exec("DELETE FROM operaciones_s2p");
        @unlink(__DIR__ . '/procurement_s2p_bi.sqlite');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['accion'] ?? '') === 'exportar_csv') {
    $rows = $pdo->query("SELECT * FROM operaciones_s2p ORDER BY fecha DESC, id DESC")->fetchAll(PDO::FETCH_ASSOC);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=reporte_ejecutivo_procurement_s2p.csv');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Doc_SAP', 'Modulo_Operativo', 'Proveedor', 'Categoria', 'Detalle', 'Spend_USD', 'Ahorro_Identificado', 'Cumple_Politica', 'Estado_S2P', 'Equipo_Cluster', 'Fecha']);

    foreach ($rows as $r) {
        fputcsv($out, [
            $r['doc_sap'],
            $r['modulo'],
            $r['proveedor'],
            $r['categoria'],
            $r['detalle'],
            $r['monto_spend'],
            $r['ahorro_potencial'],
            intval($r['cumple_politica']) === 1 ? 'SI' : 'NO',
            $r['estado_s2p'],
            $r['responsable_area'],
            $r['fecha']
        ]);
    }
    fclose($out);
    exit;
}

header("Location: index.php");
exit;
