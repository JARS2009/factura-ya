# Reglas de Desarrollo — Factura Ya

> Convenciones obligatorias para cualquier funcionalidad nueva. El sistema es
> **multitenant** (una base de datos por cliente), **multiempresa** y
> **multisucursal**. Romper una de estas reglas puede mezclar datos entre clientes.

---

## 1. Principios fundamentales

1. **Un tenant nunca ve datos de otro.** El aislamiento lo da la base de datos propia
   de cada tenant; no se simula con columnas `tenant_id`.
2. **Todo dato que pertenece a una sucursal se filtra y protege en el backend.**
   El frontend nunca es fuente de verdad para `sucursal_id` ni `empresa_id` de trabajo:
   la única fuente confiable es la sesión (`session('empresa_activa_id')`,
   `session('sucursal_activa_id')`).
3. **Autorizar siempre en el servidor.** Ocultar un botón o un ítem del menú no es seguridad.

---

## 2. Multitenancy

### 2.1 Dominios

| Host                          | Contexto                    | Rutas               |
| ----------------------------- | --------------------------- | ------------------- |
| `CENTRAL_DOMAIN`              | Central (página pública)    | `routes/web.php`    |
| `admin.CENTRAL_DOMAIN`        | Central (panel de clientes) | `routes/web.php`    |
| `{subdominio}.CENTRAL_DOMAIN` | Tenant (la aplicación)      | `routes/tenant.php` |

`routes/settings.php` y las rutas de Fortify sirven en ambos contextos.

### 2.2 Cómo se inicializa

`InitializeTenancyForTenantHosts` es un middleware **global**: inicializa el tenant antes
del enrutamiento. **No lo muevas a un grupo de rutas**: Laravel instancia los controladores
antes de los middlewares de ruta y la sesión terminaría guardada en la base central.
Por la misma razón:

- `SESSION_CONNECTION` no se define (cada tenant guarda sus sesiones en su base).
- `SESSION_DOMAIN=null` (cada subdominio tiene su propia cookie).

`tests/Feature/Tenant/SessionIsolationTest.php` protege estas dos cosas.

### 2.3 Dónde va cada cosa

| Qué                                                    | Dónde                         |
| ------------------------------------------------------ | ----------------------------- |
| Tablas de negocio (comprobantes, clientes, productos…) | `database/migrations/tenant/` |
| Tablas de la plataforma (tenants, dominios, planes…)   | `database/migrations/`        |
| Rutas de la aplicación                                 | `routes/tenant.php`           |
| Datos iniciales de cada cliente                        | `TenantDatabaseSeeder`        |

```bash
php artisan make:model Comprobante --factory      # sin --migration
```

```bash
php artisan make:migration create_comprobantes_table --path=database/migrations/tenant
```

```bash
php artisan tenants:migrate
```

`php artisan migrate` solo afecta a la base central.

### 2.4 Caché, archivos y colas

- **Caché:** usa `Cache::` con normalidad; `TenantCacheBootstrapper` lo aísla. No uses
  `Cache::tags()` (el driver `database` no lo soporta).
- **Archivos:** los discos `local` y `public` son por tenant. Un archivo público del tenant
  **no** se sirve por `/storage`: necesita una ruta como `tenant.media`, con una expresión
  regular que limite las carpetas permitidas. Certificados, XML y CDR van siempre en `local`.
- **Colas:** los jobs despachados desde un tenant se ejecutan en ese tenant.
- **Comandos y webhooks sin sesión:** entra al tenant explícitamente (`$tenant->run(...)`) y
  verifica la firma del webhook.

### 2.5 Compatibilidad de SQL

Producción usa PostgreSQL y las pruebas usan SQLite. Usa `whereLike()` / `orWhereLike()`
(no `ilike`) y evita funciones exclusivas de un motor.

### 2.6 Plan del cliente

Cada tenant tiene fecha de vencimiento (`expires_at`), `max_users` y `max_companies`,
configurables desde el panel central. Vacío significa sin límite. Además `max_documents` es
la bolsa prepago de boletas y facturas (vacío = ilimitado); lo gastado se cuenta en la tabla
`document_usage` de cada tenant.

- Pasado el día de vencimiento, `EnsureTenantIsActive` bloquea el subdominio.
- Todo código que cree o restaure usuarios o empresas debe pasar antes por
  `TenantPlanService` (`exigirCupoDeUsuario` / `exigirCupoDeEmpresa`).

---

## 3. Roles y permisos

| Rol (`slug`)    | Alcance                                                                    |
| --------------- | -------------------------------------------------------------------------- |
| `super-admin`   | Todo el tenant: empresas, sucursales, series y usuarios                    |
| `administrador` | Empresas asignadas (`empresa_user`) y sus sucursales; no gestiona usuarios |
| `operador`      | Solo las sucursales asignadas (`sucursal_user`)                            |

- Ruta completa por rol: `->middleware('rol:super-admin,administrador')`.
- Acción sobre una empresa concreta: `$user->puedeGestionarEmpresa($empresa)`, dentro de
  `FormRequest::authorize()` o con `abort_unless(...)` en el controlador.
- **Nunca** `authorize(): true` en una acción de administración.
- Un usuario sin rol no tiene ningún permiso de administración.
- No hay registro público: los usuarios se crean en el módulo Usuarios.

Las tablas `permissions` y `permission_role` existen para crecer, pero todavía no se usan.

---

## 4. Clasificación de entidades

Antes de implementar un módulo, clasifica cada entidad:

| Tipo                    | Ejemplos en facturación                     | ¿Filtra?                                 |
| ----------------------- | ------------------------------------------- | ---------------------------------------- |
| **De sucursal**         | Series, cajas, comprobantes emitidos        | Sí — tiene `sucursal_id`                 |
| **Indirecta**           | Detalle de comprobante, pagos               | Sí — hereda la sucursal de su padre      |
| **De empresa**          | Configuración SUNAT, comunicaciones de baja | Sí — por `empresa_id`                    |
| **Catálogo del tenant** | Clientes, productos, unidades de medida     | No — visibles en todo el tenant          |
| **Sucursal-aware**      | Precio o stock de un producto por sucursal  | El registro lleva `sucursal_id` validado |

---

## 5. Reglas para módulos con datos de sucursal

### 5.1 Modelo

```php
use App\Contracts\BelongsToSucursal;

class Comprobante extends Model implements BelongsToSucursal
{
    // Directa:
    public function getOwnerSucursalId(): int
    {
        return (int) $this->sucursal_id;
    }

    // Indirecta (detalle → comprobante):
    // return (int) $this->comprobante->sucursal_id;
}
```

### 5.2 Servicio

Recibe `int $sucursalId` como parámetro; **nunca** lee la sesión.

```php
class ComprobanteService
{
    /** @return Collection<int, Comprobante> */
    public function listar(int $sucursalId): Collection
    {
        return Comprobante::query()->where('sucursal_id', $sucursalId)->get();
    }

    public function crear(CreateComprobanteDTO $dto, int $sucursalId): Comprobante
    {
        return DB::transaction(function () use ($dto, $sucursalId): Comprobante {
            $data = $dto->toArray();
            $data['sucursal_id'] = $sucursalId; // FORZAR

            return Comprobante::create($data);
        });
    }
}
```

### 5.3 Controller

```php
public function store(StoreComprobanteRequest $request): RedirectResponse
{
    $this->service->crear($request->toDTO(), (int) session('sucursal_activa_id'));

    return redirect()->route('comprobantes.index')->with('success', 'Registrado correctamente.');
}
```

Los mensajes `success` y `error` se muestran solos como notificación.

### 5.4 FormRequest y DTO

- `sucursal_id` **no** es un campo validable ni una propiedad del DTO.
- Las llaves foráneas hacia entidades de sucursal se validan con el alcance de la sucursal:

```php
'serie_id' => [
    'required',
    'integer',
    Rule::exists('series', 'id')->where('sucursal_id', (int) session('sucursal_activa_id')),
],
```

### 5.5 Rutas

Van dentro del grupo `context` (exige empresa y sucursal activas). Toda ruta que lea o
modifique un registro por su id lleva además `sucursal.owns`:

```php
Route::get('comprobantes', [ComprobanteController::class, 'index'])->name('comprobantes.index');
Route::post('comprobantes', [ComprobanteController::class, 'store'])->name('comprobantes.store');
Route::get('comprobantes/{comprobante}', [ComprobanteController::class, 'show'])
    ->middleware('sucursal.owns')->name('comprobantes.show');
Route::get('comprobantes/{comprobante}/pdf', [ComprobanteController::class, 'pdf'])
    ->middleware('sucursal.owns')->name('comprobantes.pdf');
```

`sucursal.owns:comprobante` limita la verificación a un parámetro. Las rutas anidadas usan
además `->scopeBindings()` para que el hijo pertenezca al padre de la URL.

**Excepción:** la administración de empresas, sucursales y series trabaja sobre cualquier
sucursal permitida, no solo la activa; se protege con `puedeGestionarEmpresa()` y no con
`sucursal.owns`.

### 5.6 Frontend (Vue)

- **No** enviar `sucursal_id` en formularios de entidades de sucursal ni mostrar un selector.
- El alta y la edición se hacen en **modales**, como Usuarios, Empresas y Sucursales.
- Las páginas usan el layout de la aplicación (sidebar y apariencia); no crear layouts paralelos.
- Colores con las variables del tema (`bg-primary`, `text-primary`…), nunca un color de marca
  fijo: el usuario puede personalizarlo.
- Las acciones sobre un registro (editar, activar, eliminar…) van en el botón «Acciones» con
  desplegable (`components/shared/MenuAcciones.vue`), nunca como íconos sueltos en la fila o
  tarjeta.

---

## 6. Reglas propias de facturación

- **Correlativos:** el número sale de `Serie::incrementNumber()`, dentro de la misma
  transacción que crea el comprobante. Nunca `max(numero) + 1` ni un número enviado por el cliente.
  Ese método descuenta la bolsa de comprobantes: no reservar números por otra vía.
- **Serie correcta:** la serie debe ser de la sucursal activa, del tipo de comprobante
  (`BOLETA`, `FACTURA`, `NOTA_VENTA`, `GUIA_REMISION`, `NOTA_CREDITO`,
  `NOTA_DEBITO`) y estar `activo`.
- **IGV:** sale de la configuración de la empresa dueña de la sucursal
  (`$sucursal->empresa->configuracion->igv`), no de un 18 escrito en el código.
- **Totales:** se calculan en el servidor. Los importes del frontend son solo informativos.
- **Dinero:** columnas `decimal`, nunca `float`.
- **Comprobantes emitidos:** no se editan ni se borran; se anulan o se corrigen con nota de
  crédito, y queda el historial.
- **Credenciales SUNAT:** claves y certificado van cifrados y en `$hidden`. Nunca se envían al
  navegador ni se escriben en logs; un campo vacío conserva el valor guardado.
- **Datos del emisor:** ubigeo, dirección y código de establecimiento salen de la sucursal.

### 6.1 Método de emisión

Cada empresa elige `metodo_emision` (`certificado` o `pse`, con Facturalo) y `tipo_envio`
(`beta` o `produccion`), que vale para ambos métodos. Producción por PSE exige el Alta PSE
vigente. Los tokens de Facturalo van cifrados y nunca se envían al navegador; la Clave SOL
del Alta PSE no se guarda.

- `FacturacionService` registra el comprobante y es el único que elige emisor
  (`emisorPara()`): `SunatService` (Greenter) o `Pse\FacturaloEmisionService`, ambos con el
  contrato `EmisorComprobante`. Cada uno tiene su controlador, request y rutas.
- Un cambio de importes va en `App\Traits\SunatTrait` y en su copia de vista previa
  `resources/js/lib/facturacion.ts`.
- El comprobante guarda método, entorno y `datos_emision`; un reintento envía lo mismo.
- **Servicios:** no hay comprobante aparte; es la unidad `ZZ` (o `HUR`)
  (`Producto::UNIDADES_SERVICIO`, espejo `esServicio()` en el frontend). No llevan impuesto a
  las bolsas ni van en guías de remisión.
- `aceptado`: correlativo y bolsa consumidos. `rechazado`: el número no se reutiliza y la
  bolsa se devuelve. `pendiente` (sin respuesta definitiva): se reintenta con el mismo número,
  y mientras exista no se puede cambiar el método de la empresa.
- Las pruebas sustituyen `SunatTransporte` y usan `Http::fake()`: nunca llaman a SUNAT ni a
  Facturalo.

### 6.2 Notas de crédito y débito

- Son filas de `comprobantes` (tipos `07` y `08`) ligadas por `comprobante_afectado_id`.
  `NotaService` decide qué motivos y qué documento admiten una nota; no consumen la bolsa.
- La serie empieza con `F` o `B`, igual que el comprobante que corrigen.

### 6.3 Anulación (baja)

- `VoidedService`: boletas y notas de serie `B` van por Resumen Diario (RC); facturas y notas
  de serie `F`, por comunicación de baja (RA). Plazo: 7 días.
- Solo un CDR definitivo cambia el estado. Sin respuesta, la baja queda en proceso y se consulta.

### 6.4 Guías de remisión

- `GuiaRemisionService` elige emisor: `GuiaSunatService` o `Pse\FacturaloGuiaService`, ambos
  con el contrato `EmisorGuia`. Exigen `guia_activo` y una serie `T`; no consumen la bolsa.
- SUNAT no tiene pruebas para guías: con certificado propio, `beta` envía al servidor de
  `GRE_PRUEBAS_URL` (por defecto, el simulador público de Nubefact). No usar datos reales.

---

## 7. Consulta de DNI y RUC

- Pasa siempre por `App\Services\Sunat\ApiPeruService`.
- Los tokens de la plataforma (ApiPeru y cuenta de Facturalo) se guardan en el panel central,
  **Configuración**, y se leen solo con `PlatformSettingService::token()`; `APIPERU_TOKEN` y
  `FACTURALO_USER_TOKEN` del `.env` son el respaldo. Van cifrados y nunca vuelven al navegador.
- El navegador llama a `/api/dni/{dni}` y `/api/ruc/{ruc}`; el token no sale del servidor.
- No desactivar la verificación TLS ni guardar en logs el documento o la respuesta.
- La consulta solo autocompleta: el formulario debe poder llenarse a mano si la API falla.
- Guías: `ConsultaGuiaService` (rutas `facturacion/consultas/*`) trae ficha SUNAT,
  establecimientos anexos, placa y licencia. Cada consulta gasta cupo (placa y licencia no
  están en el plan gratuito): solo se llaman cuando el usuario las pide.
- Se inicia sesión con **DNI** (`users.num_doc`) o correo.

---

## 8. Pruebas

Las pruebas de tenant extienden `Tests\TenantTestCase`, que crea un tenant con su base de datos.

```php
class ComprobanteTest extends TenantTestCase
{
    public function test_only_the_active_branch_is_listed(): void
    {
        [$sucursalA, $sucursalB] = [Sucursal::factory()->create(), Sucursal::factory()->create()];

        $this->actuarComo($this->usuario(), $sucursalA)->get('/comprobantes');
    }
}
```

Cada módulo con datos de sucursal debe cubrir:

1. **Lectura:** el listado solo trae la sucursal activa.
2. **Creación:** `sucursal_id` sale de la sesión aunque el request mande otro.
3. **Acceso por id:** `sucursal.owns` responde 403 a registros de otra sucursal.
4. **Roles:** un rol sin permiso recibe 403.

---

## 9. Entidades actuales

| Entidad              | Tipo                | `BelongsToSucursal` | Protección                                                |
| -------------------- | ------------------- | ------------------- | --------------------------------------------------------- |
| Empresa              | Raíz                | —                   | `puedeGestionarEmpresa()`; alta y baja solo `super-admin` |
| ConfiguracionEmpresa | De empresa          | —                   | A través de su empresa                                    |
| Sucursal             | De empresa          | —                   | `puedeGestionarEmpresa()`; baja solo `super-admin`        |
| Serie                | De sucursal         | ✅                  | Empresa de la sucursal + `scopeBindings()`                |
| Comprobante          | De sucursal         | ✅                  | `context` + `sucursal.owns`; emite cualquier rol          |
| ComprobanteDetalle   | Indirecta           | ✅                  | A través de su comprobante                                |
| VoidedDocument       | De sucursal         | —                   | Se crea desde su comprobante (`sucursal.owns`)            |
| GuiaRemision         | De sucursal         | ✅                  | `context` + `sucursal.owns`; emite cualquier rol          |
| User                 | Catálogo del tenant | —                   | `rol:super-admin`                                         |
| Role                 | Catálogo del tenant | —                   | Sembrado, sin edición                                     |
| Tenant               | Central             | —                   | Solo `admin.CENTRAL_DOMAIN`                               |
| PlatformSetting      | Central             | —                   | Solo `admin.CENTRAL_DOMAIN`                               |
| MetodoPago           | Catálogo del tenant | —                   | `rol:super-admin,administrador` (menú Configuración)      |
| Producto             | Catálogo del tenant | —                   | `rol:super-admin,administrador` (menú Configuración)      |
| Cliente              | Catálogo del tenant | —                   | `rol:super-admin,administrador` (menú Configuración)      |

---

## 10. Lista de verificación

- [ ] La migración está en `database/migrations/tenant/` (o es realmente de la plataforma)
- [ ] El modelo implementa `BelongsToSucursal` si tiene `sucursal_id`
- [ ] El servicio recibe `int $sucursalId`, filtra los listados y lo fuerza al crear
- [ ] El FormRequest autoriza de verdad y no valida `sucursal_id`
- [ ] `Rule::exists` con alcance de sucursal para llaves foráneas
- [ ] Rutas dentro de `context`, con `sucursal.owns` donde hay un id
- [ ] El frontend no envía `sucursal_id`
- [ ] Pruebas de aislamiento y de roles
- [ ] `vendor/bin/pint --format agent`, `vendor/bin/phpstan analyse`,
      `php artisan test --compact`, `npm run check`, `npm run types:check`
