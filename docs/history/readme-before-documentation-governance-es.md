> Historical snapshot; not current usage instructions. / Documento histórico; no es una guía vigente.

[Versión en inglés](readme-before-documentation-governance.md)

# Diccionario PHP de ARP y metadatos de lectura CDS

Biblioteca Composer independiente que implementa el candidato ARP-DICT-001 aprobado y sin publicar
(`arp.dictionary/v1`), con los 11 tipos escalares y capacidades INTEGER exactas. No requiere ERP, framework web,
HTTP, SQL, ORM ni persistencia.

**PHP 8.6 es la versión mínima soportada**, sin restricción de versión máxima en Composer. PHP 8.5 y anteriores no
están soportados. El desarrollo y la aceptación se realizan con PHP 8.6; las versiones posteriores están permitidas,
pero no quedan certificadas automáticamente sin pruebas. La única dependencia directa de ejecución es el componente
independiente `symfony/yaml` 8.2, no el framework Symfony. Su dependencia transitiva es `symfony/polyfill-ctype`.
JSON, la aritmética numérica exacta y los patrones portables están implementados en esta biblioteca;
no se necesitan las extensiones BCMath ni GMP.

## API pública

```php
use Alxarafe\Arp\Dictionary\CatalogBuilder;
use Alxarafe\Arp\Dictionary\Source;

$source = new Source('module.catalog', 'package:dictionary.json', 'json', <<<'JSON'
{"apiVersion":"arp.dictionary/v1","elements":[
  {"id":"finance.amount","type":"DECIMAL","constraints":{"precision":18,"scale":2}}
]}
JSON);

$build = (new CatalogBuilder())->buildCatalog([$source]);
if (!$build->isValid()) {
    // $build->issues incluye códigos contractuales y procedencia confiable de las fuentes.
    // $build->catalog es null: no se expone ningún catálogo parcial.
    return;
}
$catalog = $build->catalog;
$resolved = $catalog->resolve('finance.amount');
$descriptor = $resolved['descriptor']; // objeto independiente; constraints siempre es un objeto
$result = $catalog->validate('finance.amount', '1.2300');
// ['valid' => true, 'normalizedValue' => '1.23', 'issues' => []]
```

`Source` contiene bytes inmutables e identidades opacas de proveedor y fuente. Las aplicaciones proporcionan
instantáneas explícitas, incluidos los bytes obtenidos por sus propios adaptadores de archivos o paquetes.
Esta API de diccionario no realiza descubrimiento ni E/S. El cargador opcional descrito abajo lee archivos confiables.

`CatalogBuilder::buildCatalog(iterable<Source>): BuildResult` valida toda la selección y rechaza IDs duplicados.
Devuelve un `Catalog` inmutable o incidencias sin catálogo. Los errores de definición se detienen en el primer defecto;
el contrato no exige ordenación global ni acumulación de errores.

`Catalog::resolve(string): array` devuelve `valid`, `issues` y `descriptor` si tiene éxito.
Los IDs desconocidos producen `DICTIONARY_ELEMENT_NOT_FOUND`.
`Catalog::validate(string, mixed): array` acepta los valores portables del contrato: booleanos para BOOLEAN y cadenas
para todos los demás tipos, incluidos enteros y DECIMAL. Los fallos nunca contienen `normalizedValue`.
Las incidencias de restricciones siguen el orden contractual. No se aplica evaluación implícita de veracidad,
recorte de espacios, redondeo ni conversión numérica nativa.

`Catalog::ids()` enumera IDs en orden ASCII ascendente.
`Catalog::provenance(id)` devuelve metadatos de diagnóstico independientes o null.
`Catalog::descriptorJson(id)` exporta el descriptor portable exacto, o null si el ID es desconocido.
Para enteros de metadatos fuera del rango nativo de PHP, `resolve()` expone un `ExactInteger` inmutable con
`__toString()` decimal; use `descriptorJson()` para conservar el tipo JSON Number al exportar descriptores.

Las instantáneas no tienen un registro global activo. El consumidor publica una construcción correcta sustituyendo
su propia referencia al catálogo; ante un fallo puede conservar la generación identificada anterior.
Los distintos contextos de aplicación o tenant mantienen catálogos independientes.
Modificar un descriptor devuelto no afecta a la validación.

## Entrada y límites

Las codificaciones aceptadas son explícitamente `json` y `yaml`. Se exige UTF-8, un único objeto raíz,
estructuras cerradas de documentos y elementos, y rechazo de claves duplicadas antes de publicar.
Las cadenas de restricciones numéricas deben ir entre comillas en ambas codificaciones.

YAML implementa el perfil portable obligatorio de ARP: mapas y secuencias en bloque o flujo,
escalares de una línea sin comillas o con comillas simples/dobles, escapes JSON entre comillas dobles,
y bloques literales o plegados (`|`, `>`, clip/strip/keep, sangría inferida).
Solo `null`, `true`, `false` en minúsculas y los lexemas numéricos JSON se resuelven implícitamente;
fechas, `yes/no/on/off`, `012`, `+1` y otras formas sin comillas siguen siendo texto. Se rechazan etiquetas,
directivas, alias, anclas, fusiones, claves duplicadas, escalares multilínea sin comillas o entrecomillados,
escapes exclusivos de YAML e indicadores explícitos de sangría de bloque.

Límites predeterminados: **1 MiB por fuente, 2048 elementos por fuente, profundidad de colecciones 128**
(la colección raíz está en el nivel 1). Los límites de bytes y elementos se pueden personalizar mediante
`new CatalogBuilder(maxDocumentBytes: ..., maxElementsPerSource: ...)`.
Los tokens numéricos de las fuentes se limitan a 256 caracteres ASCII, exponente absoluto 128 y magnitud absoluta
estrictamente inferior a 10^128, antes de cualquier conversión numérica nativa.
Los números admitidos conservan su precisión matemática y el tipo JSON Number. Las cadenas de restricciones
numéricas mantienen su límite independiente de 4096 dígitos, al igual que los límites existentes de
512 caracteres por patrón y 4096 puntos de código para la entrada de patrones.
Las infracciones de recursos producen `DICTIONARY_LIMIT_EXCEEDED`; la sintaxis no admitida produce
`DICTIONARY_DOCUMENT_INVALID`.

## Reproducir las pruebas de aceptación

`contract.ref`, `listget-contract.ref` y `write-contract.ref` fijan el árbol contractual con metadatos normalizados
`4e15c64c3e0cee881003d8bf6f41e09aafff415b` (META-001 y META-002A).
META-002B2 implementa los candidatos fijados de configuración y descubrimiento mediante
`Alxarafe\Arp\Dictionary\Configuration\ApplicationCatalog($canonicalApplicationRoot, $registry, $writeOperations)`.
Llamar a `load()` explícitamente al arrancar; `resolve()` reutiliza la instantánea aceptada (o carga una vez).
`config/databases.yaml` es obligatorio. La ausencia de `physical-bindings.yaml` equivale a vinculaciones vacías;
la ausencia de `metadata-discovery.yaml` equivale a `roots: [metadata]`. Un archivo presente inválido o inaccesible falla.
El registro asocia referencias opacas de configuración con `['driver' => string, 'factory' => Closure]`.
La factoría recibe `(string $physicalId, array $target)` con componentes separados connection/table/database/schema;
debe aplicar los defaults y overrides recibidos o fallar. Los secretos y defaults del proveedor pertenecen a la aplicación.
No se interpolan variables ni se publican destinos automáticamente. Un `load()` fallido lanza `ConfigurationFailure`
y conserva la instantánea y generación previas. Sin instantánea previa, falla el arranque.
El host debe serializar el acceso y mantener estable el árbol canónico durante la carga, por ejemplo mediante
una instantánea inmutable del despliegue. La recarga dinámica queda fuera de este incremento.

La demo CRUD utiliza `demo/application/` (con descubrimiento predeterminado) y mantiene el registro explícito del destino.
`ARP_DEMO_APPLICATION_ROOT` permite elegir otra raíz de aplicación confiable dentro de su contenedor.
Los namespaces internos `Cds` y las identidades públicas no cambian. Véase
[implementación y evidencia Docker](../conformance.md#arp-meta-002b2--configuration-and-discovery).
[ARP-INTEGER-002](../integer-002.md) documenta la sustitución incompatible de tipos, las capacidades verificadas
y las limitaciones restantes. Los resultados de candidatos o etiquetas anteriores siguen siendo evidencia histórica;
no se crea ninguna versión publicada aquí. Las pruebas leen directamente el manifiesto y los fixtures originales;
los resultados esperados no se copian a este repositorio. El runner rechaza otro SHA o entradas contractuales editadas.
Un fixture con un sustituto Unicode deliberadamente no emparejado se representa mediante bytes UTF-8 inválidos
en el límite de valores PHP, sin cambiar su expectativa.

Use una copia independiente de ese commit contractual e indique su ruta:

```sh
composer install
ARP_CONTRACT_PATH=/path/to/pinned/arp-contract \
  ARP_WRITE_CONTRACT_PATH=/path/to/pinned/arp-contract composer test
ARP_CONTRACT_PATH=/path/to/pinned/arp-contract composer test:structure
```

El comando estructural necesita Python 3 con las dependencias de `tools/requirements.txt` del contrato.
Ejecuta las comprobaciones de esquemas e integridad y las pruebas de regresión de sus verificadores;
son comprobaciones distintas de la conformidad semántica PHP.

Una imagen local PHP 8.6 puede ejecutar Composer y las pruebas PHP en un contenedor aislado,
sin iniciar ni modificar `arp-php-test` ni ninguna base de datos:

```sh
docker run --rm --user "$(id -u):$(id -g)" \
  -v "$PWD:/app" -w /app arp-php-test-app:latest composer install --no-interaction

docker run --rm --network none --user "$(id -u):$(id -g)" \
  -v "$PWD:/app:ro" -v /path/to/pinned/arp-contract:/contract:ro \
  -e ARP_CONTRACT_PATH=/contract -e ARP_WRITE_CONTRACT_PATH=/contract \
  -w /app arp-php-test-app:latest composer test
```

Véanse [arquitectura](../architecture.md) y [evidencia de aceptación](../conformance.md).

## Metadatos de lectura CDS

El resolutor puro, la API de publicación por generaciones, los escenarios compartidos exactos y los límites están
documentados en [ARP-CDS-READ-002](../cds-read-002.md). No añade dependencias HTTP, SQL, ORM ni persistencia.

## Proveedor opcional de metadatos físicos

[ARP-CDS-READ-003](../cds-read-003.md) documenta el adaptador independiente de base de datos real,
generación diferida, invalidación explícita, persistencia y recuperación opcionales de YAML físico,
pruebas Docker aisladas y las decisiones mínimas LIST/GET todavía pendientes.
El resolutor puro de diccionario/CDS sigue siendo utilizable sin SQL, HTTP, ORM ni el driver del adaptador.

## LIST/GET con PDO y MariaDB

La lectura neutral y el proveedor opcional MariaDB 12.3 se describen en
[docs/sql-php-001.md](../sql-php-001.md), incluida la ejecución de pruebas sin BD y la integración real opcional.
Ese informe conserva la evidencia anterior. La [matriz INTEGER](../integer-conformance.json) registra la cobertura
anterior de los 93 vectores también presentes en la revisión actual de `listget-contract.ref`.

## Estilo de código

El código PHP sigue PSR-12. La configuración está en `phpcs.xml.dist` y las reglas de editor en `.editorconfig`:

```sh
composer lint   # comprueba PSR-12
composer fix    # aplica las correcciones automáticas
```

## Escrituras gestionadas candidatas en MariaDB

[ARP-CRUD-001B](../crud-001b.md) implementa un camino real CREATE/UPDATE/DELETE sobre las definiciones,
el catálogo y los proveedores LIST/GET existentes de `demo.items`. Las escrituras utilizan parámetros,
transacciones propias, comprobaciones UPDATE por campo y evidencias DELETE vinculadas a la lectura.
La [matriz INTEGER histórica](../integer-conformance.json) distingue 52 casos nativos compartidos de escritura de
65 vectores no ejecutados. La [matriz anterior](../crud-conformance.json) sigue siendo evidencia histórica.
INTEGER admite capacidades de 8/16/32/64 bits con y sin signo, sin alias; no se afirma conformidad CRUD completa.
Ejecute `providers/crud-docker.py` contra la revisión limpia de `write-contract.ref` para pruebas aisladas
reproducibles.

## Carga inicial CSV para la demostración

[ARP-SEED-001](../seed-001.md) añade `CsvTable` y `CsvSeedLoader` para preparar `demo.items` desde un CSV UTF-8
con cabecera, separador configurable, campos entrecomillados y valores exactos. La prevalidación completa reutiliza
el camino CREATE de `CrudHost` sin DML; la carga usa el CREATE gestionado existente.

```bash
export ARP_WRITE_CONTRACT_PATH=/path/to/pinned/arp-contract
export ARP_DB_PASSWORD='...'
php demo/seed/prepare.php --database=arp_seed_demo --host=127.0.0.1 --user=root
composer test:seed
```

La preparación solo acepta bases `arp_seed_*`, crea el esquema con el SQL de ejemplo del contrato y descarta
únicamente la base nueva ante un error. Una segunda ejecución no duplica ni borra registros.

## Separación de pruebas CRUD y SQL

[ARP-TEST-002](../test-002.md) cierra las dos discrepancias del núcleo sin modificar el contrato neutral.
La [matriz actualizada](../test-002-conformance.json) registra 96 pases CRUD y 49 LIST/GET genéricos,
sin excepciones ni opciones de tolerancia. `composer test:core` es estricto y obligatorio en CI.
El [inventario ARP-TEST-001](../test-001-inventory.json) conserva la separación entre núcleo, adaptador e
integración; sus matrices y brechas anteriores permanecen como evidencia histórica.

## Metadatos CRUD declarativos mínimos

ARP-META-003B utiliza el contrato `e8e4aa55d818640c86e45e4ec37ae0761c5a3783`. Una definición lógica solo necesita
`apiVersion: arp.logical/v1` e `id`: omitir `physical` utiliza `id`, y omitir `fields` indica que no hay especializaciones.
Los `fields` de una proyección siguen siendo explícitos y ordenados. Omitir `operations` declara las cinco operaciones
CRUD básicas en una proyección directa, o hereda las del origen en una derivada; `[]` no declara ninguna.
Se rechazan null y las ampliaciones de campos u operaciones derivadas. La publicación, la capacidad del proveedor
y la autorización siguen siendo explícitas e independientes. El resolver de solo lectura sigue rechazando escrituras.

`demo/application-minimal` lo demuestra sin diccionario ni archivo de presentación. Ejecutar
`demo/crud-run check-minimal` para las comprobaciones HTTP/MariaDB; `check` conserva las pruebas con metadatos explícitos
anteriores. `composer test:minimal-crud` ejecuta los 27 fixtures compartidos. Véase la [evidencia](../conformance.md).

## Publicación declarativa

ARP-META-006B fija el contrato `d7a6d289d3f4a74a229ea62b742d42a2d3e10f26`.
`config/publications.yaml` utiliza `apiVersion: arp.publications/v1` y un mapa `publications` por destino público.
Cada entrada puede seleccionar `projection` (por defecto: ID del destino) y `operations` (por defecto: operaciones
de la proyección resuelta). Las operaciones explícitas solo pueden reducir ese conjunto; `[]` no permite ninguna.
Los campos conservan el orden de la proyección. Un archivo ausente no publica destinos. Una carga inválida conserva
el catálogo anterior y su registro de destinos. `ApplicationCatalog::targets()` proporciona los registros de los
hosts; estos aplican la publicación además de la habilitación técnica y la autorización actual de la aplicación.
Publicar no concede capacidades ni permisos. Ambas configuraciones de demo publican ahora `demo.items`
declarativamente. `composer test:publications` verifica los 27 fixtures compartidos y las pruebas de recarga atómica
y acceso en los hosts. Se mantienen las rutas HTTP y el aislamiento de la base de datos. No se introduce RBAC,
un sistema de autenticación, publicación automática ni enrutamiento entre bases de datos.

## Perfil HTTP CRUD genérico

ARP-API-001/002B implementa `arp-demo-php-crud/2` con el contrato
`e096085177d59b02a997e8a9528dc784cd2af823`. Cada petición CRUD requiere el Bearer en memoria existente:
`GET /demo/crud/targets`, `GET /demo/crud/metadata?target=<public-target>` y `POST /demo/crud/invoke`.
Los metadatos exigen un destino público explícito y devuelven `arp.metadata/v1`; el catálogo usa `arp.targets/v1`.
`/demo/info` anuncia `crud.targets`, `crud.metadata`, `crud.invoke` y `crudProtocol`.

`CrudApiProfile` deriva del modelo resuelto los campos ordenados, identidad, restricciones exactas y capacidades
por campo. Intersecta declaración, publicación, evidencia técnica confiable y autorización actual, y exige GET
para reconciliar escrituras. La presencia sigue la regla del ejecutor de entrada explícita/omisión null verificada;
los defaults no demostrados nunca conceden CREATE. Las sondas ejecutan lecturas acotadas y transacciones sin DML.
El transporte genérico no contiene campos específicos de una entidad; `demo/crud-composition.php` conserva las
restricciones del recurso semilla, conexión y autorización. Siguen deshabilitadas la autorización parcial de
proyecciones, referencias opacas entre peticiones, identidades generadas y escrituras compuestas. Los valores base
de UPDATE, consentimiento DELETE y recuperación de escrituras inciertas conservan sus garantías existentes.
Véase la [evidencia de aceptación](../conformance.md).

Ejecutar `composer test:api` dentro del runner PHP Docker con el contrato fijado montado, y
`demo/crud-run check` / `check-minimal` para HTTP real. PHP y los clientes HTTP de prueba se ejecutan en Docker;
el lanzador anfitrión solo orquesta contenedores aislados. Los 43 vectores del oráculo contractual comprueban
estructura y semántica de fixtures, separados de la evidencia de capacidades del runtime.

## Segundo recurso CRUD declarativo (ARP-MVP-001A)

La demo MariaDB publica `demo.items` y `demo.customers` mediante la misma API CRUD genérica.
Customers utiliza la clave primaria INTEGER `id` asignada manualmente y un STRING `name` obligatorio de
hasta 100 caracteres. Solo necesita declaraciones logical, projection y publication; los metadatos físicos
proceden de MariaDB. No se añade ningún controlador de entidad. Una corrección acotada del resolvedor admite
`maximumLength` de STRING en el perfil CRUD mínimo y rechaza longitudes superiores a la capacidad física observada.

`demo/seed/customers.sql` prepara explícitamente tres clientes junto a los 30 items originales intactos.
La preparación solo actúa en la base `arp_seed_` con marca de propiedad; repetirla conserva tablas y registros
existentes. `demo/crud-resources.php` autoriza recursos físicos, operaciones y campos de forma independiente.
La publicación no concede permisos y las peticiones no pueden aportar conexiones ni localizadores físicos.

Ejecutar `ARP_WRITE_CONTRACT_PATH=/ruta/contrato-fijado python3 demo/crud-run check-resources`
para las pruebas Docker HTTP/MariaDB afectadas, o `check-minimal` para la variante de aplicación mínima.
Ambos comandos detienen sus contenedores aislados en `finally`. Véanse las [instrucciones](../../demo/CRUD.md).