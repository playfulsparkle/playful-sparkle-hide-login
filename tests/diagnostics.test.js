"use strict";

const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");

/**
 * Minimal classList implementation for diagnostics unit tests.
 */
class FakeClassList {
	constructor() {
		this.values = new Set();
	}

	add(...values) {
		values.forEach((value) => this.values.add(value));
	}

	remove(...values) {
		values.forEach((value) => this.values.delete(value));
	}

	toggle(value, force) {
		if (force) {
			this.values.add(value);
		} else {
			this.values.delete(value);
		}
	}
}

/**
 * Minimal DOM element implementation for diagnostics unit tests.
 */
class FakeElement {
	constructor() {
		this.classList = new FakeClassList();
		this.disabled = false;
		this.hidden = false;
		this.checked = false;
		this.attributes = {};
		this.children = [];
		this.paragraph = null;
		this.nodeType = 1;
		this.tBodies = [{ replaceChildren: () => {}, appendChild: () => {} }];
	}

	setAttribute(name, value) {
		this.attributes[name] = String(value);
	}

	getAttribute(name) {
		return Object.prototype.hasOwnProperty.call(this.attributes, name)
			? this.attributes[name]
			: null;
	}

	removeAttribute(name) {
		delete this.attributes[name];
	}

	className = "";
	textContent = "";

	querySelector(selector) {
		return "p" === selector ? this.paragraph : null;
	}

	appendChild(child) {
		this.children.push(child);

		if ("P" === child.tagName) {
			this.paragraph = child;
		}
	}
}

const elements = {};
[
	"pshl-health-scan",
	"pshl-health-spinner",
	"pshl-health-status",
	"pshl-health-results",
	"pshl-cache-scan",
	"pshl-cache-spinner",
	"pshl-cache-status",
	"pshl-cache-results",
	"pshl-exposure-scan",
	"pshl-exposure-cancel",
	"pshl-exposure-spinner",
	"pshl-exposure-status",
	"pshl-exposure-results",
	"pshl-exposure-rendered",
].forEach((id) => {
	elements[id] = new FakeElement();
});

const documentListeners = {};
const document = {
	getElementById(id) {
		return elements[id] || null;
	},
	createElement(tagName) {
		const element = new FakeElement();
		element.tagName = tagName.toUpperCase();
		element.ownerDocument = document;
		return element;
	},
	addEventListener(name, callback) {
		documentListeners[name] = callback;
	},
	body: { ownerDocument: null },
};

document.body.ownerDocument = document;

elements["pshl-exposure-results"].tBodies[0].ownerDocument = document;

["pshl-health-status", "pshl-exposure-status", "pshl-cache-status"].forEach(
	(id) => {
		elements[id].parentElement = new FakeElement();
	},
);

let nextResponse;
let lastRequest;

const diagnosticSettings = {
	ajaxUrl: "https://example.test/wp-admin/admin-ajax.php",
	network: true,
	healthAction: "health",
	healthNonce: "health-nonce",
	exposureAction: "exposure",
	exposureNonce: "exposure-nonce",
	cacheAction: "cache",
	cacheNonce: "cache-nonce",
	genericErrorText: "Error",
	invalidText: "Invalid",
	cancelText: "Cancelled",
	emptyText: "Empty",
	healthCompleteText: "Local health complete",
	statusPassedText: "Local passed",
	inspectText: "Local inspect",
	findingCountText: "Found: %d",
	typePageText: "Local page",
	findingDefaultText: "Local default reference",
};
const source = fs.readFileSync(
	path.join(__dirname, "..", "assets", "js", "diagnostics.js"),
	"utf8",
);

vm.runInNewContext(source, {
	window: {
		playfulSparkleHideLoginDiagnostics: diagnosticSettings,
	},
	document,
	fetch: (url, options) => {
		lastRequest = { url, options };
		return Promise.resolve(nextResponse);
	},
	FormData,
	AbortController,
});

test("uses localized completion and status labels without changing status CSS codes", async () => {
	const rows = [];

	const body = elements["pshl-health-results"].tBodies[0];

	body.replaceChildren = () => {
		rows.length = 0;
	};

	body.appendChild = (row) => rows.push(row);

	nextResponse = {
		ok: true,
		text: () =>
			Promise.resolve(
				JSON.stringify({
					success: true,
					data: {
						results: [
							{
								check: "Check",
								status: "Passed",
								result: "Result",
								details: "Details",
							},
						],
					},
				}),
			),
	};

	documentListeners.click({
		target: {
			closest: (selector) =>
				"#pshl-health-scan" === selector
					? elements["pshl-health-scan"]
					: null,
		},
	});

	await new Promise((resolve) => setTimeout(resolve, 0));

	expect(elements["pshl-health-status"].paragraph.textContent).toBe(
		"Local health complete",
	);

	const status = rows[0].children[1].children[0];

	expect(status.textContent).toBe("Local passed");

	expect(status.className).toBe("pshl-status-success");
});

test("exposure links identify their location for screen readers", async () => {
	const rows = [];

	const body = elements["pshl-exposure-results"].tBodies[0];

	body.replaceChildren = () => {
		rows.length = 0;
	};

	body.appendChild = (row) => rows.push(row);

	nextResponse = {
		ok: true,
		text: () =>
			Promise.resolve(
				JSON.stringify({
					success: true,
					data: {
						done: true,
						findings: [
							{
								location: "About page",
								type: "Page",
								finding: "Default endpoint",
								details: "",
								action: "/edit",
							},
						],
					},
				}),
			),
	};

	documentListeners.click({
		target: {
			closest: (selector) =>
				"#pshl-exposure-scan" === selector
					? elements["pshl-exposure-scan"]
					: null,
		},
	});

	await new Promise((resolve) => setTimeout(resolve, 0));

	const link = rows[0].children[4].children[0];

	expect(rows[0].children[1].textContent).toBe("Local page");

	expect(rows[0].children[2].textContent).toBe("Local default reference");

	expect(link.textContent).toBe("Local inspect");

	expect(link.children[0].className).toBe("screen-reader-text");

	expect(link.children[0].textContent).toContain("About page");

	expect(elements["pshl-exposure-status"].paragraph.textContent).toBe(
		"Found: 1",
	);
});

test("diagnostic notices use a persistent live region for errors and results", async () => {
	const notice = elements["pshl-health-status"];

	notice.setAttribute("role", "status");

	notice.setAttribute("aria-live", "polite");

	nextResponse = {
		ok: true,
		text: () =>
			Promise.resolve(
				JSON.stringify({
					success: false,
					data: { message: "The check failed." },
				}),
			),
	};

	documentListeners.click({
		target: {
			closest: (selector) =>
				"#pshl-health-scan" === selector
					? elements[selector.slice(1)]
					: null,
		},
	});

	await new Promise((resolve) => setTimeout(resolve, 0));

	expect(lastRequest.options.body.get("network")).toBe("1");

	expect(notice.getAttribute("role")).toBe("status");

	expect(notice.getAttribute("aria-live")).toBe("polite");

	expect(notice.paragraph.textContent).toBe("The check failed.");

	nextResponse = {
		ok: true,
		text: () =>
			Promise.resolve(
				JSON.stringify({ success: true, data: { results: [] } }),
			),
	};

	documentListeners.click({
		target: {
			closest: (selector) =>
				"#pshl-health-scan" === selector
					? elements[selector.slice(1)]
					: null,
		},
	});

	await new Promise((resolve) => setTimeout(resolve, 0));

	expect(notice.getAttribute("role")).toBe("status");

	expect(notice.getAttribute("aria-live")).toBe("polite");
});

test("health scan remains focusable and ignores repeated clicks while running", async () => {
	let resolveResponse;

	nextResponse = new Promise((resolve) => {
		resolveResponse = resolve;
	});

	const click = () =>
		documentListeners.click({
			target: {
				closest: (selector) =>
					"#pshl-health-scan" === selector
						? elements["pshl-health-scan"]
						: null,
			},
		});

	click();

	expect(elements["pshl-health-scan"].disabled).toBe(false);

	expect(elements["pshl-health-scan"].getAttribute("aria-disabled")).toBe(
		"true",
	);

	const request = lastRequest;

	click();

	expect(lastRequest).toBe(request);

	resolveResponse({
		ok: true,
		text: () =>
			Promise.resolve(
				JSON.stringify({ success: true, data: { results: [] } }),
			),
	});

	await new Promise((resolve) => setTimeout(resolve, 0));

	expect(elements["pshl-health-scan"].getAttribute("aria-disabled")).toBe(
		null,
	);
});

test("exposure scan reports pages it could not inspect instead of a clean result", async () => {
	const rows = [];
	const body = elements["pshl-exposure-results"].tBodies[0];

	body.replaceChildren = () => {
		rows.length = 0;
	};
	body.appendChild = (row) => rows.push(row);
	diagnosticSettings.uncheckedCountText = "Unchecked: %d";

	nextResponse = {
		ok: true,
		text: () =>
			Promise.resolve(
				JSON.stringify({
					success: true,
					data: {
						done: true,
						inconclusive: [{ location: "/", details: "HTTP status: 500" }],
					},
				}),
			),
	};

	documentListeners.click({
		target: {
			closest: (selector) =>
				"#pshl-exposure-scan" === selector
					? elements["pshl-exposure-scan"]
					: null,
		},
	});

	await new Promise((resolve) => setTimeout(resolve, 0));

	expect(rows).toHaveLength(1);
	expect(elements["pshl-exposure-status"].paragraph.textContent).toBe(
		"Empty Unchecked: 1",
	);
});
