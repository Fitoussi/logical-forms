/**
 * Compile Logical Forms JavaScript and SCSS entry points.
 *
 * Preserve source paths under build/js and build/css. Sass partials
 * beginning with an underscore compile through their importing entry.
 */
const fs = require('node:fs/promises');
const path = require('node:path');
const esbuild = require('esbuild');
const sass = require('sass');

const root = __dirname;

async function findSources(directory, extension) {
  const entries = await fs.readdir(directory, { withFileTypes: true });
  const sources = [];

  for (const entry of entries) {
    const fullPath = path.join(directory, entry.name);

    if (entry.isDirectory()) {
      sources.push(...await findSources(fullPath, extension));
    } else if (entry.name.endsWith(extension) && !entry.name.startsWith('_')) {
      sources.push(fullPath);
    }
  }

  return sources;
}

async function build() {
  const jsRoot = path.join(root, 'assets/js');
  const scssRoot = path.join(root, 'assets/scss');
  const jsSources = await findSources(jsRoot, '.js');
  const scssSources = await findSources(scssRoot, '.scss');

  for (const source of jsSources) {
    const relative = path.relative(jsRoot, source).replace(/\.js$/, '.min.js');

    await esbuild.build({
      entryPoints: [source],
      outfile: path.join(root, 'build/js', relative),
      bundle: true,
      minify: true,
      sourcemap: true,
      format: 'iife',
      target: ['es2017'],
      absWorkingDir: root,
    });
  }

  for (const source of scssSources) {
    const relative = path.relative(scssRoot, source).replace(/\.scss$/, '.css');
    const output = path.join(root, 'build/css', relative);
    const expanded = sass.compile(source, { style: 'expanded' });
    const compressed = sass.compile(source, { style: 'compressed' });

    await fs.mkdir(path.dirname(output), { recursive: true });
    await fs.writeFile(output, expanded.css + '\n');
    await fs.writeFile(output.replace(/\.css$/, '.min.css'), compressed.css + '\n');
  }

  await require('./src/Admin/Settings/assets/build.cjs').build({
    root,
    output: path.join(root, 'build'),
  });

  const dragMetadata = JSON.parse(await fs.readFile(path.join(root, 'node_modules/sortablejs/package.json'), 'utf8'));
  const dragLicense = await fs.readFile(path.join(root, 'node_modules/sortablejs/LICENSE'), 'utf8');
  await fs.writeFile(path.join(root, 'build/licenses/sortablejs.txt'), 'SortableJS ' + dragMetadata.version + ' (' + dragMetadata.license + ')\n\n' + dragLicense);

  console.log('Built ' + jsSources.length + ' JavaScript and ' + scssSources.length + ' SCSS entry points.');
}

build().catch((error) => {
  console.error(error.message);
  process.exitCode = 1;
});
