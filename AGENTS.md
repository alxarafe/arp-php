# Instrucciones para Codex

## Formato del código

- Antes de generar o modificar código, lee el archivo `.editorconfig` de este repositorio.
- Aplica las reglas de la sección `[*]` y las de la sección correspondiente a la extensión del archivo, incluidas
  las opciones específicas de JetBrains cuando sean aplicables.
- Respeta la codificación, los finales de línea, la sangría, los espacios, la colocación de llaves y las reglas de
  saltos y longitud de línea definidas allí.
- Si hay archivos `.editorconfig` en subdirectorios, aplica las reglas que correspondan al archivo modificado.
- Si existe un formateador configurado en el proyecto, úsalo para comprobar el formato de los archivos modificados;
  evita reformatear archivos ajenos a la tarea.

## Documentación bilingüe

- Cualquier modificación de `README.md` debe mantener `README_es.md` sincronizado con contenido equivalente.
- `README.md` debe estar en inglés y `README_es.md` en español, con enlaces recíprocos al principio.

## Gobernanza documental de Alxarafe

- El inglés es canónico. Mantén README equivalentes y una introducción, instalación, inicio rápido y ejemplo básico
  en español. Las guías avanzadas, integración, migración, contratos y referencias pueden permanecer en inglés.
  Identifica los enlaces desde español a documentos solo en inglés con `(English)`.
- Mantén los README concisos y comprensibles sin contexto previo: qué es, utilidad, requisitos, instalación,
  prueba reproducible con Docker, ejemplo mínimo, estado y licencia. No incluyas identificadores internos ni historiales QA.
- Usa `docs/README.md` como índice general, `docs/public/README.md` como índice público y `llms.txt` como entrada para IA.
  Las traducciones mantienen la ruta relativa y nombre del original bajo `docs/public/es/` frente a `docs/public/en/`.
- Organiza la documentación siguiendo AUR: `docs/architecture/`, `docs/contracts/` (transversales), `docs/design/`,
  `docs/examples/`, `docs/history/`, `docs/proposals/`, `docs/qa/` y áreas funcionales de `docs/public/`.
  Los contratos públicos pertenecen a su área funcional. No crees directorios vacíos ni traslades ejemplos ejecutables
  o evidencias consumidas por herramientas sin verificar referencias y evitar regresiones.
- Conserva las evidencias históricas; distingue capacidades actuales, propuestas y versiones publicadas.
  Mantén `CHANGELOG.md` para cambios relevantes y `CONTRIBUTING.md` para instrucciones de contribución.
- Actualiza documentación junto con código y contratos. Verifica enlaces, ejemplos e instalación independiente antes
  de publicar. No anuncies capacidades ni rutas de instalación sin evidencia. No adoptes políticas de ramas o
  herramientas específicas de AUR automáticamente. Comunica cualquier regresión y solicita aprobación para desviaciones.
