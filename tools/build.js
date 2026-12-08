#!/usr/bin/env node
/**
 * Build the minified assets (assets/js/*.min.js, assets/css/*.min.css).
 *
 *   node tools/build.js
 *
 * Needs the `typescript` package (used only as a JavaScript parser): either
 * installed (`npm i -D typescript`) or pointed to with TYPESCRIPT_PATH, e.g. the
 * copy bundled with VS Code:
 *   TYPESCRIPT_PATH=".../Microsoft VS Code/resources/app/extensions/node_modules/typescript" node tools/build.js
 *
 * JavaScript: comments and indentation are removed, names are kept. Line breaks
 * are kept as single newlines, so automatic semicolon insertion cannot change
 * meaning. The result is parsed again and must yield exactly the same tokens.
 *
 * CSS: comments and redundant whitespace are removed; quoted strings and url()
 * values are kept as they are. The result must equal the source once all
 * whitespace and comments are ignored.
 *
 * PHP serves a minified file only while it is at least as new as its source,
 * so an edited source is never shadowed by an outdated build.
 */
'use strict';

const fs = require('fs');
const path = require('path');

const ts = require(process.env.TYPESCRIPT_PATH || 'typescript');
const root = path.resolve(__dirname, '..');
// Any JavaScript line terminator (LF, CR, LS, PS).
const LINE_BREAK = new RegExp('[' + String.fromCharCode(10, 13, 0x2028, 0x2029) + ']');
// After these tokens the code must continue, so a line break cannot end a statement
// (no automatic semicolon); before a closing brace one is inserted with or without it.
const CONTINUES = new Set(['{', '(', '[', ',', ';', ':', '?', '.', '?.', '=', '==', '===', '!=', '!==', '<', '>', '<=', '>=', '&&', '||', '??', '+', '-', '*', '/', '%', '!', '~', '&', '|', '^', '=>', '+=', '-=', '*=', '/=', '%=', '&&=', '||=', '??=']);

function tokens(source) {
	const file = ts.createSourceFile('file.js', source, ts.ScriptTarget.Latest, true, ts.ScriptKind.JS);
	if (file.parseDiagnostics && file.parseDiagnostics.length) {
		throw new Error('Parse error: ' + ts.flattenDiagnosticMessageText(file.parseDiagnostics[0].messageText, '\n'));
	}
	const list = [];
	(function walk(node) {
		if (node.kind >= ts.SyntaxKind.FirstJSDocNode && node.kind <= ts.SyntaxKind.LastJSDocNode) {
			return;
		}
		const children = node.getChildren(file);
		if (!children.length) {
			if (node.kind !== ts.SyntaxKind.EndOfFileToken) {
				list.push({text: node.getText(file), start: node.getStart(file), end: node.end});
			}
			return;
		}
		children.forEach(walk);
	})(file);
	return list;
}

function minifyJs(source) {
	const list = tokens(source);
	let out = '';
	list.forEach(function (token, index) {
		if (index) {
			const previous = list[index - 1];
			const gap = source.slice(previous.end, token.start);
			const left = previous.text.slice(-1);
			const right = token.text.charAt(0);
			if (LINE_BREAK.test(gap) && !CONTINUES.has(previous.text) && token.text !== '}') {
				out += '\n';
			} else if (gap && (
				(/[\w$\\]/.test(left) && /[\w$\\]/.test(right)) ||
				(left === '+' && right === '+') || (left === '-' && right === '-') ||
				(left === '/' && (right === '/' || right === '*')) ||
				(left === '.' && /\d/.test(right))
			)) {
				out += ' ';
			}
		}
		out += token.text;
	});
	const check = tokens(out).map(function (token) { return token.text; });
	const expected = list.map(function (token) { return token.text; });
	if (check.length !== expected.length || check.some(function (text, index) { return text !== expected[index]; })) {
		throw new Error('Minified JavaScript does not match the source tokens');
	}
	return out + '\n';
}

// Split CSS into quoted strings / url() values (kept verbatim) and the rest.
function cssParts(source) {
	const parts = [];
	const pattern = /("(?:[^"\\\n]|\\.)*"|'(?:[^'\\\n]|\\.)*'|url\(\s*[^)"'\s][^)]*\))/g;
	let last = 0;
	let match;
	while ((match = pattern.exec(source))) {
		parts.push({code: true, text: source.slice(last, match.index)});
		parts.push({code: false, text: match[0]});
		last = match.index + match[0].length;
	}
	parts.push({code: true, text: source.slice(last)});
	return parts;
}

function stripCssComments(source) {
	return cssParts(source).map(function (part) { return part.code ? part.text.replace(/\/\*[\s\S]*?\*\//g, '') : part.text; }).join('');
}

function minifyCss(source) {
	const out = cssParts(stripCssComments(source)).map(function (part) {
		if (!part.code) {
			return part.text;
		}
		return part.text
			.replace(/\s+/g, ' ')
			.replace(/\s*([{};,>])\s*/g, '$1')
			.replace(/:\s+/g, ':')
			.replace(/;}/g, '}');
	}).join('').trim();

	const squash = function (css) {
		return cssParts(stripCssComments(css)).map(function (part) { return part.code ? part.text.replace(/\s+/g, '').replace(/;}/g, '}') : part.text; }).join('');
	};
	if (squash(out) !== squash(source)) {
		throw new Error('Minified CSS does not match the source');
	}
	return out + '\n';
}

const jobs = [
	['assets/js/afe-filter.js', 'assets/js/afe-filter.min.js', minifyJs],
	['assets/js/afe-enhancements.js', 'assets/js/afe-enhancements.min.js', minifyJs],
	['assets/css/afe-filter.css', 'assets/css/afe-filter.min.css', minifyCss],
];

jobs.forEach(function (job) {
	const source = fs.readFileSync(path.join(root, job[0]), 'utf8');
	const result = job[2](source);
	fs.writeFileSync(path.join(root, job[1]), result);
	const before = Buffer.byteLength(source);
	const after = Buffer.byteLength(result);
	console.log(job[1] + ': ' + before + ' -> ' + after + ' bytes (' + Math.round((1 - after / before) * 100) + '% smaller)');
});
