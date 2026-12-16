// Adapted from Firefly 6.17.0 diagram-panzoom-script.js.
const MIN_SCALE = 0.5;
const MAX_SCALE = 5;
const SCALE_STEP = 1.2;
const clampScale = (value) => Math.min(MAX_SCALE, Math.max(MIN_SCALE, value));


/** 根据当前主题选择可见的 SVG/img 目标 */
function selectTarget(container) {
	var isDark = document.documentElement.classList.contains("dark");
	var lightEl = container.querySelector(".mermaid-svg-light svg");
	var darkEl = container.querySelector(".mermaid-svg-dark svg");
	if (lightEl && darkEl) return isDark ? darkEl : lightEl;
	return container.querySelector("svg, img, .diagram-panzoom-target");
}

export function attachPanZoom(container,scope,labels) {
	if (container.dataset.pzInit === "true") return;
	container.dataset.pzInit = "true";

	// 收集所有可操作的目标元素（Mermaid 有 light+dark 两个 SVG）
	var targets = Array.from(
		container.querySelectorAll(
			".mermaid-svg-light svg, .mermaid-svg-dark svg",
		),
	);
	if (targets.length === 0) {
		const single = container.querySelector(
			"svg, img, .diagram-panzoom-target",
		);
		if (single) targets = [single];
	}
	if (targets.length === 0) return;

	// 动态获取当前可见目标（主题切换后自动跟随）
	const getActiveTarget = () => selectTarget(container) || targets[0];

	const state = { scale: 1, tx: 0, ty: 0 };
	const apply = () => {
		targets.forEach((t) => {
			t.style.transformOrigin = "center center";
			t.style.transform = `translate(${state.tx}px,${state.ty}px) scale(${state.scale})`;
		});
	};
	const reset = () => {
		state.scale = 1;
		state.tx = 0;
		state.ty = 0;
		apply();
	};
	const zoomBy = (f, ox, oy) => {
		const prev = state.scale;
		const next = clampScale(prev * f);
		if (next === prev) return;
		if (typeof ox === "number" && typeof oy === "number") {
			const r = getActiveTarget().getBoundingClientRect();
			const dx = ox - (r.left + r.width / 2);
			const dy = oy - (r.top + r.height / 2);
			const ratio = next / prev;
			state.tx -= dx * (ratio - 1);
			state.ty -= dy * (ratio - 1);
		}
		state.scale = next;
		apply();
	};

	// 控制栏
	const controls = document.createElement("div");
	controls.className = "diagram-controls";
	[
		["+", labels.diagramZoomIn, () => zoomBy(SCALE_STEP)],
		["−", labels.diagramZoomOut, () => zoomBy(1 / SCALE_STEP)],
		["↺", labels.diagramReset, reset],
		["⛶", labels.diagramFullscreen, () => openFullscreen(container,scope,labels)],
	].forEach((b) => {
		const el = document.createElement("button");
		el.type = "button";
		el.className = "diagram-ctrl-btn";
		el.textContent = b[0];
		el.title = b[1];
		el.setAttribute("aria-label", b[1]);
		el.addEventListener("click", (e) => {
			e.preventDefault();
			e.stopPropagation();
			b[2]();
		});
		controls.appendChild(el);
	});
	container.appendChild(controls);

	// 拖拽平移
	let dragging = false;
	let sx = 0;
	let sy = 0;
	let stx = 0;
	let sty = 0;
	container.addEventListener("pointerdown", (e) => {
		if (e.pointerType === "touch") return;
		if (e.button !== 0) return;
		if (e.target.closest(".diagram-controls")) return;
		dragging = true;
		sx = e.clientX;
		sy = e.clientY;
		stx = state.tx;
		sty = state.ty;
		container.setPointerCapture?.(e.pointerId);
		container.style.cursor = "grabbing";
	});
	container.addEventListener("pointermove", (e) => {
		if (!dragging) return;
		state.tx = stx + (e.clientX - sx);
		state.ty = sty + (e.clientY - sy);
		apply();
	});
	const endDrag = (e) => {
		if (!dragging) return;
		dragging = false;
		container.releasePointerCapture?.(e.pointerId);
		container.style.cursor = "";
	};
	container.addEventListener("pointerup", endDrag);
	container.addEventListener("pointercancel", endDrag);

	// 双击
	container.addEventListener("dblclick", (e) => {
		if (e.target.closest(".diagram-controls")) return;
		if (state.scale !== 1) reset();
		else zoomBy(SCALE_STEP * SCALE_STEP, e.clientX, e.clientY);
	});

	apply();
}

function openFullscreen(container,scope,labels) {
	// 重新选择当前主题对应的目标元素
	var currentTarget = selectTarget(container);
	if (!currentTarget) return;

	const overlay = document.createElement("dialog");
	const diagramName = currentTarget.getAttribute("aria-label") || currentTarget.alt || labels.diagramFullscreen;
	overlay.setAttribute("aria-label", diagramName);
	overlay.className = "diagram-fullscreen-overlay";

	const content = document.createElement("div");
	content.className = "diagram-fs-content";

	const clone = new Image();
	clone.alt = diagramName;
	let svgUrl;
	const syncImage = () => {
		const target = selectTarget(container);
		if (svgUrl) URL.revokeObjectURL(svgUrl);
		if (target instanceof SVGSVGElement) {
			const svg = target.cloneNode(true);
			svg.style.removeProperty("transform");
			clone.style.width = target.getAttribute("width") || "100%";
			const height = target.getAttribute("height");
			clone.style.height = height && /^\d+(?:\.\d+)?$/.test(height) ? `${height}px` : height || "";
			const alignment = svg.getAttribute("preserveAspectRatio")?.match(/^x(Min|Mid|Max)Y(Min|Mid|Max)\b/);
			const position = {Min:"0%",Mid:"50%",Max:"100%"};
			clone.style.objectPosition = alignment ? `${position[alignment[1]]} ${position[alignment[2]]}` : "";
			const box = svg.viewBox.baseVal;
			if (box.width && box.height) {
				svg.setAttribute("width", box.width);
				svg.setAttribute("height", box.height);
			}
			svgUrl = URL.createObjectURL(new Blob([new XMLSerializer().serializeToString(svg)], {type:"image/svg+xml"}));
			clone.src = svgUrl;
		} else if (target) clone.src = target.src;
	};
	const watchTheme = new MutationObserver(syncImage);
	watchTheme.observe(document.documentElement, {attributes:true, attributeFilter:["class"]});
	watchTheme.observe(container, {subtree:true, attributes:true, attributeFilter:["src"]});
	syncImage();
	content.appendChild(clone);

	const fsControls = document.createElement("div");
	fsControls.className = "diagram-fs-controls";

	const st = { scale: 1, tx: 0, ty: 0 };
	const apply = () => {
		clone.style.transformOrigin = "center center";
		clone.style.transform = `translate(${st.tx}px,${st.ty}px) scale(${st.scale})`;
	};
	const zoom = (f, ox, oy) => {
		const prev = st.scale;
		const next = clampScale(prev * f);
		if (next === prev) return;
		if (typeof ox === "number" && typeof oy === "number") {
			const r = clone.getBoundingClientRect();
			const dx = ox - (r.left + r.width / 2);
			const dy = oy - (r.top + r.height / 2);
			const ratio = next / prev;
			st.tx -= dx * (ratio - 1);
			st.ty -= dy * (ratio - 1);
		}
		st.scale = next;
		apply();
	};
	const rst = () => {
		st.scale = 1;
		st.tx = 0;
		st.ty = 0;
		apply();
	};
	const close = () => {
		if (!overlay.isConnected) return;
		scope.signal.removeEventListener("abort",close);
		document.removeEventListener("keydown", onKey);
		overlay.close();
		overlay.remove();
		watchTheme.disconnect();
		if (svgUrl) URL.revokeObjectURL(svgUrl);
		container.querySelector(".diagram-controls button:last-child")?.focus({preventScroll:true});
	};
	const onKey = (e) => {
		if (e.key === "Escape") { e.preventDefault(); close(); }
	};

	[
		["+", labels.diagramZoomIn, () => zoom(SCALE_STEP)],
		["−", labels.diagramZoomOut, () => zoom(1 / SCALE_STEP)],
		["↺", labels.diagramReset, rst],
		["✕", labels.diagramClose, close],
	].forEach((b) => {
		const el = document.createElement("button");
		el.type = "button";
		el.className = "diagram-ctrl-btn";
		el.textContent = b[0];
		el.title = b[1];
		el.setAttribute("aria-label", b[1]);
		el.addEventListener("click", (e) => {
			e.preventDefault();
			e.stopPropagation();
			b[2]();
		});
		fsControls.appendChild(el);
	});

	// 全屏滚轮缩放
	content.addEventListener(
		"wheel",
		(e) => {
			e.preventDefault();
			zoom(e.deltaY < 0 ? SCALE_STEP : 1 / SCALE_STEP, e.clientX, e.clientY);
		},
		{ passive: false },
	);

	const pointers = new Map();
	let gesture;
	const sample = () => {
		const [first, second] = pointers.values();
		if (!second) return { ...first, distance: 0 };
		return { x: (first.x + second.x) / 2, y: (first.y + second.y) / 2,
			distance: Math.hypot(second.x - first.x, second.y - first.y) };
	};
	const beginGesture = () => {
		const {left,top,width,height} = clone.getBoundingClientRect();
		gesture = { ...sample(), ...st, centerX: left + width / 2, centerY: top + height / 2 };
	};
	const pointerPosition = (event) => ({ x: event.clientX, y: event.clientY });
	content.addEventListener("pointerdown", (e) => {
		if (e.button !== 0 || pointers.size === 2) return;
		pointers.set(e.pointerId, pointerPosition(e));
		content.setPointerCapture?.(e.pointerId);
		beginGesture();
	});
	content.addEventListener("pointermove", (e) => {
		if (!pointers.has(e.pointerId)) return;
		pointers.set(e.pointerId, pointerPosition(e));
		const {x,y,distance} = sample();
		st.scale = gesture.distance > 0 ? clampScale(gesture.scale * distance / gesture.distance) : gesture.scale;
		const change = st.scale / gesture.scale - 1;
		// Keep the same point of the diagram under the moving midpoint of the fingers.
		st.tx = gesture.tx + x - gesture.x - (gesture.x - gesture.centerX) * change;
		st.ty = gesture.ty + y - gesture.y - (gesture.y - gesture.centerY) * change;
		apply();
	});
	const fEnd = (e) => {
		if (!pointers.delete(e.pointerId)) return;
		if (pointers.size) beginGesture();
		else gesture = undefined;
	};
	content.addEventListener("pointerup", fEnd);
	content.addEventListener("pointercancel", fEnd);
	content.addEventListener("lostpointercapture", fEnd);

	// 背景点击关闭
	overlay.addEventListener("click", (e) => {
		if (e.target === overlay) close();
	});

	overlay.appendChild(content);
	overlay.appendChild(fsControls);
	document.body.appendChild(overlay);
	overlay.showModal();
	fsControls.lastElementChild.focus();
	document.addEventListener("keydown", onKey);
	scope.dispose(close);
}
