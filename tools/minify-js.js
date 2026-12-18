import { readdir, readFile, writeFile } from 'node:fs/promises';
import { join, relative, resolve } from 'node:path';
import { transform } from 'esbuild';

const publicJsDirectory = resolve('public/js');
const checkOnly = process.argv.includes('--check');

async function collectJavaScriptFiles(directory) {
    const files = [];

    for (const entry of await readdir(directory, { withFileTypes: true })) {
        const path = join(directory, entry.name);

        if (entry.isDirectory()) {
            files.push(...await collectJavaScriptFiles(path));
        } else if (entry.isFile() && entry.name.endsWith('.js') && !entry.name.endsWith('.min.js')) {
            files.push(path);
        }
    }

    return files;
}

const sourceFiles = await collectJavaScriptFiles(publicJsDirectory);

if (sourceFiles.length === 0) {
    throw new Error(`В ${publicJsDirectory} не найдены JS-файлы для сборки.`);
}

for (const sourcePath of sourceFiles) {
    const outputPath = sourcePath.replace(/\.js$/, '.min.js');
    const relativePath = relative(process.cwd(), sourcePath);

    if (checkOnly) {
        let output;

        try {
            output = await readFile(outputPath, 'utf8');
        } catch {
            throw new Error(`Не найден минифицированный файл: ${relative(process.cwd(), outputPath)}. Запусти npm run minify:js.`);
        }

        if (!output.trim()) {
            throw new Error(`Минифицированный файл пуст: ${relative(process.cwd(), outputPath)}.`);
        }

        await transform(output, { loader: 'js', target: 'es2020' });
        console.log(`OK ${relativePath}`);
        continue;
    }

    const source = await readFile(sourcePath, 'utf8');
    const result = await transform(source, {
        loader: 'js',
        target: 'es2020',
        minifyWhitespace: true,
        minifySyntax: true,
        // Файлы подключаются отдельными script-тегами и могут обмениваться
        // глобальными именами. Не переименовываем идентификаторы между сборками.
        minifyIdentifiers: false,
        legalComments: 'none',
    });

    await writeFile(outputPath, `${result.code}\n`);
    console.log(`MIN ${relativePath} → ${relative(process.cwd(), outputPath)}`);
}

if (checkOnly) {
    console.log(`Проверено минифицированных JS-файлов: ${sourceFiles.length}.`);
} else {
    console.log(`Минифицировано JS-файлов: ${sourceFiles.length}.`);
}
