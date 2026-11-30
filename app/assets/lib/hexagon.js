/*
 * Barney's hexagon, standing on a point, its corners rounded by ROUNDING of its radius: the shape a
 * project is shown in (its picture, the dashboard's panels and Barney's own cells). The small mark
 * (the favicon, the wordmark) keeps sharp corners, which at that size would read as a circle.
 * images/hexagon.svg is the same shape for CSS masks (the Avatar), at radius 50 in a 100 square.
 */
export const ROUNDING = 0.18;

/** An SVG path of the hexagon of `radius` centred on (cx, cy). */
export function hexagonPath(radius, cx = 0, cy = 0) {
	const corner = radius * ROUNDING;
	// Each corner is 120°: the arc meets the sides corner / √3 away from the point, along each side.
	const along = corner / Math.sqrt(3) / radius;
	const points = Array.from({ length: 6 }, (_, k) => {
		const a = Math.PI / 180 * (-90 + 60 * k);
		return [cx + radius * Math.cos(a), cy + radius * Math.sin(a)];
	});
	const towards = (from, to, t) => [from[0] + (to[0] - from[0]) * t, from[1] + (to[1] - from[1]) * t];
	const f = ([x, y]) => x.toFixed(2) + ',' + y.toFixed(2);
	let d = '';
	points.forEach((point, k) => {
		const before = towards(point, points[(k + 5) % 6], along);
		const after = towards(point, points[(k + 1) % 6], along);
		d += (0 === k ? 'M' : 'L') + f(before) + 'A' + corner.toFixed(2) + ',' + corner.toFixed(2) + ' 0 0 1 ' + f(after);
	});
	return d + 'Z';
}
