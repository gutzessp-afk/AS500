# Plan de módulos ERP para SULA Core (referencia: ClickBalance)

Investigación del 10-nov-2026, hecha con el sitio de ClickBalance y dos comparadores. Este documento compara lo que ofrece ClickBalance con lo que ya tiene SULA Core y propone en qué orden construir lo que falta.

## 1. Cómo vende ClickBalance

- **No hay planes con nombre ni precios públicos.** Todo se cotiza según los usuarios, los módulos, los almacenes y el volumen de operación. Su lema es «activa solo los módulos que necesitas».
- Un comparador (ADN Fiscal, sin verificar) dice que cuesta desde **$5,452 MXN al año**, que se cobra por usuario y que 100 timbres CFDI cuestan $180.
- Ofrece una demo gratuita e implementación guiada (catálogos, configuración y capacitación).
- Atiende a micro, pequeñas y medianas empresas. Tiene giros específicos como «Fábricas de muebles», «Manufactura» y «Fabricación».

## 2. Módulos de ClickBalance y su equivalente en SULA Core

| Módulo ClickBalance | Qué hace | SULA Core hoy |
|---|---|---|
| **Producción** | Órdenes de producción con etapas definibles, descuento automático de insumos, entrada de producto terminado, costeo por orden (MP + MO + indirectos), trazabilidad por lote y registro de mermas | **Parcial.** Hay planos, despiece con IA, explosión de materiales y PDF de producción por área. Faltan órdenes de producción con etapas y el consumo real de material |
| BOM (giro muebles) | Lista de materiales y fórmula de ensamble por modelo | **Sí, y mejor.** El despiece (subensambles → piezas → material) es la BOM, y la IA lo arma desde el plano |
| **Inventarios** | Existencias en tiempo real, multialmacén, transferencias, ajustes, conteo físico contra sistema | **No hay** |
| **Compras** | Solicitud → orden de compra → recepción → cuenta por pagar; artículos por serie o importación | **No hay.** La pestaña «Compras» de la cotización solo calcula qué comprar |
| **Comercial y ventas** | CRM, flujo cotización → pedido → remisión → factura, listas de precio por cliente, comisiones | **Parcial.** Hay cotizaciones con revisiones congeladas, parámetros por cliente y simulador. Faltan pedido, remisión y CRM |
| Facturación CFDI 4.0 | Timbrado y kiosco de autofactura | **No hay.** Requiere un PAC |
| **Contabilidad** | Pólizas automáticas por cada operación, descarga de XML del SAT, contabilidad electrónica, estados financieros | **No hay** |
| **Bancos** | Importar estado de cuenta, conciliar pagos contra facturas | **No hay** |
| **Nómina** | Incidencias, cálculo, timbrado, IMSS e INFONAVIT, dispersión | **No hay** |
| Punto de venta | Mostrador, corte de caja | No aplica a SULA (fabrica sobre pedido) |
| Clia (IA) | Preguntas en lenguaje natural, informes automáticos | **Parcial.** La IA lee planos; no responde preguntas sobre el negocio |
| Business Intelligence | Tablero de métricas | **Sí.** Tablero en Inicio y en Producción |
| Bitácora | (no la anuncian) | **Sí, y mejor.** Journal inmutable de cada cambio |

**Dónde SULA Core ya es mejor:** el despiece con IA directo del PDF, el costeo con lámina por calibre, merma y plan de corte, las cotizaciones con versiones congeladas y la auditoría inmutable. ClickBalance no anuncia nada de metal: perfiles, lámina por calibre ni aprovechamiento de material.

## 3. Plan por fases

Cada fase se apoya en la anterior. El orden sigue el flujo real de SULA: **plano → despiece → cotización → pedido → compra → producción → entrega → cobro**.

### Fase 1 · Órdenes de producción
- Una cotización aprobada se convierte en una **orden de producción** con folio OP, pedido, fecha de entrega y cantidad.
- **Etapas configurables** de SULA, por ejemplo: corte, doblez, soldadura, pintura, carpintería, armado y empaque. El PDF del despiece ya se arma por área.
- Tablero tipo kanban por etapa, avance por pieza o subensamble y registro de mermas.
- Costo real contra costo cotizado al cerrar la orden.

### Fase 2 · Inventario de materiales
- Almacenes y existencias por material del catálogo (lámina en hojas, tubo en tramos, herrajes en piezas).
- Movimientos con usuario y referencia (entrada, salida a OP, transferencia, ajuste) usando el journal que ya existe.
- Al liberar una OP se apartan los materiales de la explosión; al cerrarla se descuentan.
- Conteo físico y diferencias.

### Fase 3 · Compras y proveedores
- Catálogo de proveedores (hoy `materiales.proveedor` es solo texto).
- Requisición automática: lo que piden las OP menos las existencias.
- Orden de compra → recepción (entra al inventario y actualiza el historial de precios) → cuenta por pagar.

### Fase 4 · Ventas completas
- Pedido y remisión a partir de la cotización aprobada; clientes con datos fiscales y contactos.
- Cuentas por cobrar con saldos y vencimientos.
- CFDI 4.0 con un PAC (requiere contratar timbres; decisión de negocio).

### Fase 5 · Finanzas
- Bancos: importar estado de cuenta y conciliar contra cobros y pagos.
- Pólizas automáticas (ventas, compras, bancos) y exportación al contador. Una contabilidad completa con declaraciones queda fuera de alcance: lo realista es integrarse con el sistema del contador.

### Fuera de alcance por ahora
- Nómina: conviene un servicio especializado por el timbrado y el IMSS.
- Punto de venta y app de rutas: no son el negocio de SULA.

## 4. Decisiones pendientes
1. ¿Las etapas de producción son las mismas para todos los muebles o dependen del tipo (metal o madera)?
2. ¿Quieres facturar desde SULA Core (contratar un PAC) o el contador seguirá facturando?
3. ¿Cuántas personas usarán el sistema a la vez? Con varias en red conviene volver a un servidor de base de datos. SQLite funciona muy bien para una máquina.

## Fuentes
- https://clickbalance.com/soluciones · /soluciones/produccion · /soluciones/inventarios · /soluciones/comercial · /soluciones/contabilidad · /soluciones/compras · /soluciones/bancos · /soluciones/nomina
- https://clickbalance.com/para/fabricas-muebles · https://clickbalance.com/para/manufactura
- https://clickbalance.com/aplicaciones/punto-de-venta · /aplicaciones/clickbalance-clia · /aplicaciones/cb-rutas
- https://www.comparasoftware.com/clickbalance · https://adnfiscal.com/herramientas/clickbalance/ (terceros)
