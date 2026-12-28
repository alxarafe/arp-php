[English](README.md)

# ARP-PHP

ARP-PHP es la implementación en PHP de Alxarafe Resource Platform (ARP), una plataforma para construir aplicaciones
empresariales mediante definiciones declarativas de datos, recursos y operaciones. Permite reutilizar la validación,
los metadatos y la infraestructura CRUD (creación, lectura, actualización y eliminación) sin implementarlos por
separado para cada recurso.

La biblioteca es independiente de frameworks web y tecnologías de interfaz de usuario. Admite diccionarios escalares,
metadatos lógicos de recursos, introspección física de bases de datos, publicación declarativa y un perfil HTTP CRUD
genérico. La demostración MariaDB expone dos recursos mediante la misma API. Las capacidades varían según el proveedor.

## Requisitos e instalación

Para el uso nativo se requiere PHP 8.6 o posterior y Composer. El desarrollo utiliza PHP 8.6.
La dependencia directa de ejecución es `symfony/yaml` 8.2, no el framework Symfony.
Para instalar las dependencias de una copia del repositorio, ejecuta `composer install` en su raíz. Consulta la
[aplicación de integración](https://github.com/alxarafe/arp-php-test) como ejemplo de consumo mediante Composer.

## Prueba con Docker

Se requiere Docker, Python 3 y una copia independiente y limpia de [ARP-Contract](https://github.com/alxarafe/arp-contract)
en la revisión indicada en [write-contract.ref](write-contract.ref). No es necesario instalar PHP en el equipo.
Desde la raíz de ARP-PHP, sustituye la ruta de ejemplo por la de tu copia fijada del contrato:

```sh
export ARP_WRITE_CONTRACT_PATH=/absolute/path/to/pinned/arp-contract
python3 demo/crud-run check-resources
```

Ejecuta comprobaciones HTTP/MariaDB reales para `demo.items` y `demo.customers` y detiene sus recursos aislados al acabar.
Para el uso interactivo, consulta las [instrucciones de la demostración CRUD](demo/CRUD.md).

## Uso de la biblioteca

Valida un decimal mediante un diccionario declarativo (tras cargar el autoload de Composer):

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
    return;
}
$catalog = $build->catalog;
$result = $catalog->validate('finance.amount', '1.2300');
// ['valid' => true, 'normalizedValue' => '1.23', 'issues' => []]
```

## Pruebas y documentación

- [Primeros pasos](docs/public/es/getting-started/getting-started.md).
- [Índice documental](docs/README.md) y [documentación pública](docs/public/README.md).
- [Evidencias de aceptación (English)](docs/conformance.md) y [comandos históricos de pruebas (English)](docs/history/readme-before-documentation-governance.md#reproduce-acceptance-tests).
  Utiliza los archivos de referencia de contratos actuales, no los commits literales históricos.
- [Punto de entrada para IA (English)](llms.txt).

## Estado y licencia

ARP-PHP está en desarrollo. La demostración HTTP es exclusivamente local, no un despliegue de producción ni una
certificación de conformidad completa con ARP. Consulta la implementación y los contratos fijados para conocer
el comportamiento admitido. Licencia [Apache 2.0](LICENSE).
