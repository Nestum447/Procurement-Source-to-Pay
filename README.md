# Procurement & Source-to-Pay Command Center BI

Aplicación web ejecutiva en **Glassmorphism Dark Mode** diseñada para representar **"Un día en la vida de un Especialista de Procurement, Source-to-Pay y Supply Chain"**, con filtros combinados por **flujo operativo** y **área del cluster**.

---

## 🎯 Cobertura de Procesos Operativos y Estratégicos

1. **Gestión Integral Source-to-Pay (SAP):** Monitoreo desde la orden de compra (`OC`) y recepción de servicios (`MIGO`) hasta la liberación de facturas bloqueadas o parqueadas (`MIRO`).
2. **Colaboración Interáreas en Cluster:** Filtro dinámico por equipo (`Procurement Local`, `Finanzas & AP`, `Operaciones Almacén`, `Logística & EHS`, `Supply Chain & BI`, `Cluster Regional`) combinado con la vista por proceso.
3. **Altas y Homologación de Proveedores:** Control de solicitudes de nuevos proveedores, debida diligencia y homologación regional en el maestro de proveedores.
4. **Maquila y Terceros en Almacén:** Supervisión de operaciones de maquila interna (armado de kits, reetiquetado) y cumplimiento de seguridad/SLA de equipos terceros en planta.
5. **Análisis de Spend e Iniciativas Supply Chain:** Ranking de principales proveedores por monto gestionado, ahorros identificados y proyectos de eficiencia regional.

---

## 📂 Estructura del Repositorio

```text
├── Dockerfile                  # Contenedor Apache + PHP 8.2 + SQLite
├── index.php                   # Command Center S2P, filtros combinados y Chart.js
├── acciones.php                # Importación CSV (SAP/Excel), altas, desbloqueo (✔) y exportación
├── db.php                      # Conexión PDO SQLite y precarga de operaciones por área
├── ejemplo_procurement_s2p.csv # Plantilla CSV lista para importar
└── README.md                   # Documentación ejecutiva para portafolio y entrevistas
```

---

## 🚀 Ejecución Local con Docker

```bash
docker build -t procurement-s2p-bi .
docker run -p 8080:80 procurement-s2p-bi
```
Abrir en el navegador: `http://localhost:8080`
