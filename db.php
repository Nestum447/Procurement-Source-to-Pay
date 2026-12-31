<?php
$dbFile = __DIR__ . '/procurement_s2p_bi.sqlite';
$esNueva = !file_exists($dbFile);

try {
    $pdo = new PDO('sqlite:' . $dbFile);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $pdo->exec("CREATE TABLE IF NOT EXISTS operaciones_s2p (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        doc_sap TEXT NOT NULL,
        modulo TEXT NOT NULL,
        proveedor TEXT NOT NULL,
        categoria TEXT NOT NULL,
        detalle TEXT NOT NULL,
        monto_spend REAL NOT NULL,
        ahorro_potencial REAL NOT NULL DEFAULT 0,
        cumple_politica INTEGER NOT NULL DEFAULT 1,
        estado_s2p TEXT NOT NULL,
        responsable_area TEXT NOT NULL,
        fecha TEXT NOT NULL
    )");

    if ($esNueva) {
        $datosEjemplo = [
            ['OC-45008912', 'Source-to-Pay', 'Empaques Industriales S.A.', 'Material Empaque', 'Factura parqueada en SAP (MIRO) pendiente de recepción de servicio (MIGO)', 18500.00, 920.00, 1, 'Factura Bloqueada', 'Finanzas & AP', '2026-12-28'],
            ['OC-45008915', 'Source-to-Pay', 'Transportes del Istmo', 'Fletes Regionales', 'OC aprobada y recepción confirmada; programada para pago en corrida semanal', 24200.00, 1450.00, 1, 'Liberada a Pago', 'Finanzas & AP', '2026-12-29'],
            ['OC-45008919', 'Source-to-Pay', 'Suministros Técnicos Global', 'MRO Planta', 'Compra urgente sin licitación previa; desviación de política documentada', 6400.00, 0.00, 0, 'Desviación Política', 'Procurement Local', '2026-12-29'],
            ['ALT-90021', 'Altas & Homologación', 'Soluciones Logísticas Norte', 'Operador 3PL', 'Alta de nuevo proveedor en validación de compliance fiscal y matriz bancaria', 15000.00, 1200.00, 1, 'Alta en Revisión', 'Procurement Local', '2026-12-30'],
            ['ALT-90024', 'Altas & Homologación', 'Químicos y Resinas Centro', 'Materia Prima', 'Homologación regional aprobada en SAP Vendor Master con acuerdo marco', 42000.00, 3150.00, 1, 'Homologado', 'Cluster Regional', '2026-12-27'],
            ['MAQ-3045', 'Maquila & Terceros', 'ServiMaquila Express', 'Maquila Almacén', 'Armado de 4,500 kits promocionales en bodega central (SLA 98.5% cumplido)', 12800.00, 640.00, 1, 'En Ejecución SLA', 'Operaciones Almacén', '2026-12-30'],
            ['MAQ-3048', 'Maquila & Terceros', 'Seguridad y Montacargas S.A.', 'Servicios Terceros', 'Personal tercero en patio de maniobras; pendiente renovación póliza seguridad', 9500.00, 0.00, 0, 'Alerta Compliance', 'Logística & EHS', '2026-12-30'],
            ['INI-7011', 'Spend & Supply Chain', 'Plásticos y Termoformados', 'Insumos Producción', 'Consolidación de volumen trimestral en cluster regional (-6.5% tarifa)', 54000.00, 3510.00, 1, 'Iniciativa Activa', 'Supply Chain & BI', '2026-12-31'],
            ['OC-45008925', 'Source-to-Pay', 'Aceros y Perfiles S.A.', 'Mantenimiento', 'Factura bloqueada por diferencia de 2.1% entre precio OC y factura proveedor', 11200.00, 235.00, 1, 'Factura Bloqueada', 'Finanzas & AP', '2026-12-31'],
            ['INI-7014', 'Spend & Supply Chain', 'Operadora Portuaria Sur', 'Comercio Exterior', 'Optimización de ventanas de descarga para reducir demoras y estadías', 31000.00, 2480.00, 1, 'Iniciativa Activa', 'Logística & EHS', '2026-12-31']
        ];

        $stmt = $pdo->prepare("INSERT INTO operaciones_s2p (doc_sap, modulo, proveedor, categoria, detalle, monto_spend, ahorro_potencial, cumple_politica, estado_s2p, responsable_area, fecha) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        foreach ($datosEjemplo as $fila) {
            $stmt->execute($fila);
        }
    }
} catch (PDOException $e) {
    die("Error de conexión SQLite: " . $e->getMessage());
}
