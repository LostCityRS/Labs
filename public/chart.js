const day = 86_400_000;

export function xpSeries({samples, start, now, days}) {
  let baseline = false, previous = null, running = 0;
  const points = days ? Array.from({length:days}, (_,i) => ({at:start+i*day,count:0,running:null})) : [];
  for (const [at,value] of samples) {
    if (at < start) { baseline = true; previous = value; continue; }
    if (at > now) break;
    if (previous !== null) running += value-previous;
    previous = value;
    if (!days) points.push({at,count:1,running});
    else {
      const point = points[Math.floor((at-start)/day)];
      point.count++;
      point.running = running;
    }
  }
  let last = baseline ? 0 : null;
  for (const point of points) {
    if (point.count) last = point.running;
    else point.running = last;
  }
  return {points,baseline};
}

const hourMs = 3_600_000;
// Snapshots only arrive at logout, so every gap includes the time offline before that session;
// gaps over an hour are mostly offline time, so only shorter ones count as steady training.
export function xpRates(samples, start, now) {
  const steps = [];
  for (let i = 1; i < samples.length; i++) {
    const [from, before] = samples[i-1], [to, after] = samples[i], rate = (after-before)/10/((to-from)/hourMs);
    if (to > start && to <= now) steps.push({from, to, rate, steady:rate > 0 && to-from <= hourMs});
  }
  return steps;
}

// Weighted by time, so a three-minute gap counts for less than an hour-long one.
export function rateP75(steps) {
  const steady = steps.filter(s => s.steady).sort((a,b) => a.rate-b.rate);
  const total = steady.reduce((sum,s) => sum+s.to-s.from, 0);
  let seen = 0;
  return steady.find(s => (seen += s.to-s.from) >= total*0.75)?.rate ?? null;
}

// Player history arrives as raw snapshots; every other chart is already a display-unit series.
function playerChart({samples, start, now, days, mode}) {
  if (mode === 'rate') {
    const steps = xpRates(samples, start, now);
    const points = steps.map(s => [s.from, s.rate]);
    if (steps.length) points.push([steps.at(-1).to, 0]);
    return {name:'XP per hour', unit:'XP/hr', measure:'average', zero:true, zoom:true, start, now, end:now, steps, compact:true, fill:true, lines:[{points}]};
  }
  const {points, baseline} = xpSeries({samples, start, now, days});
  const values = points.map(p => [p.at, p.running === null ? null : p.running/10]);
  if (!days && baseline && (!values.length || values[0][0] > start)) values.unshift([start, 0]);
  return {name:'XP gained', unit:'XP', signed:true, zero:true, daily:days > 0, start, now, end:days ? start+days*day : now, lines:[{points:values}]};
}

// Without this, a line holds its last value straight across time nobody measured.
export function breakGaps(points, every) {
  return points.flatMap((p,i) => points[i+1]?.[0]-p[0] > every ? [p, [p[0]+every, null]] : [p]);
}

// Daily values belong to their own UTC day only; other series hold their last value until the next update.
export function valueAt(points, t, daily) {
  if (daily) return points.find(p => p[0] === Math.floor(t/day)*day)?.[1] ?? null;
  let value = null;
  for (const [at,v] of points) {
    if (at > t) break;
    value = v;
  }
  return value;
}

export function windowValue(points, from, to, daily, measure) {
  if (measure === 'average') {
    // The plot holds each rate until the next snapshot, including the final zero.
    if (!points.length || to <= from || to <= points[0][0]) return null;
    const left = Math.max(from, points[0][0]);
    let area = 0;
    for (let i = 0; i < points.length && points[i][0] < to; i++) {
      const [at, rate] = points[i], end = i+1 < points.length ? Math.min(to, points[i+1][0]) : to;
      if (end > left) area += rate * (end - Math.max(at, left));
    }
    return area / (to-left);
  }
  if (measure === 'sum') {
    const inside = points.filter(([at,v]) => v !== null && at >= Math.floor(from/day)*day && at <= Math.floor(to/day)*day);
    return inside.length ? inside.reduce((total,[,v]) => total+v, 0) : null;
  }
  const first = valueAt(points, from, daily), last = valueAt(points, to, daily);
  return first === null || last === null ? null : last-first;
}

export function durationLabel(ms) {
  const minutes = Math.round(ms/60_000);
  const days = Math.floor(minutes/1440), hours = Math.floor(minutes/60)%24;
  // Past a day, minutes are noise.
  if (days) return [`${days}d`, hours ? `${hours} hr` : ''].filter(Boolean).join(' ');
  return [hours ? `${hours} hr` : '', minutes%60 ? `${minutes%60}m` : ''].filter(Boolean).join(' ') || '<1m';
}

export function windowLength(from, to, daily, measure) {
  if (!daily) return durationLabel(to-from);
  return `${Math.floor(to/day)-Math.floor(from/day)+(measure === 'sum' ? 1 : 0)}d`;
}

const hour = x => `${String(x).padStart(2,'0')}:00`;
const count = new Intl.NumberFormat('en-GB');
const rank = (x, total) => Math.round(10**(x-2)/100*total);
// Non-time x axes; x is the hour, or log10 of the top percentile plus 2 out of `total` ranked players.
export const AXES = {
  hour: {one: x => `${hour(x)} UTC`, range: (a,b) => `${hour(a)}–${hour(b)} UTC`},
  players: {
    one: (x, total) => { const n = rank(x, total); return `<b>${count.format(n)} player${n === 1 ? '' : 's'}</b>`; },
    // A range starts after the player held at its left edge, matching the share gained across it.
    range: (a, b, total) => { const from = rank(a, total)+1, to = rank(b, total); return `<b>${from > to ? 'No players' : from === to ? `Player ${count.format(to)}` : `Players ${count.format(from)}–${count.format(to)}`}</b>`; },
  },
};

const date = new Intl.DateTimeFormat('en-GB', {timeZone:'UTC', day:'numeric', month:'short'});
const clock = new Intl.DateTimeFormat('en-GB', {timeZone:'UTC', hour:'2-digit', minute:'2-digit'});
const compact = new Intl.NumberFormat('en-GB', {notation:'compact', maximumFractionDigits:1});

const stamp = t => `${date.format(t)} ${clock.format(t)}`;

export function chartEvents(events, start, end, x) {
  return events.filter(({at,until}) => until === undefined ? at >= start && at <= end : at < end && until > start)
    .map(({at,until,text}) => {
      const left = x(Math.max(at,start)), right = until === undefined ? left : x(Math.min(until,end));
      const when = until === undefined ? stamp(at) : `${stamp(at)} – ${stamp(until)}`;
      return {left,right,when:when+' UTC',text};
    });
}

export function distinctAccounts(history, from, to) {
  const first = Math.floor(from/day)*day;
  let total = 0;
  for (let t = first; t <= to; t += day) {
    if (!history[t]) return null;
    // Only the first observation of an account in this selection counts.
    for (const [previous, n] of history[t]) if (previous < first) total += n;
  }
  return total;
}

function render(wrap, input) {
  const data = input.samples ? playerChart(input) : input;
  const {now, daily, unit, measure = 'delta'} = data;
  const every = daily ? day : data.every;
  const lines = every ? data.lines.map(l => ({...l, points:breakGaps(l.points, every)})) : data.lines;
  let {start, end} = data;
  const axis = data.axis && AXES[data.axis.format];
  const scope = wrap.closest('section');
  const readout = scope.querySelector('.hover-readout'), status = scope.querySelector('.hover-status');
  const number = (v, sign) => data.compact ? compact.format(v) : new Intl.NumberFormat('en-GB', {maximumFractionDigits:data.decimals ?? 0, signDisplay:sign ? 'exceptZero' : 'auto'}).format(v);
  const withUnit = n => unit === '%' ? `${n}%` : `${n} ${unit}`;
  const format = v => v === null ? 'No data' : withUnit(number(v, data.signed));
  const formatWindow = v => v === null ? 'No data' : measure === 'average' ? `Avg: ${withUnit(count.format(Math.round(v)))}` : unit === 'XP' ? `${number(v, true)}xp` : withUnit(number(v, true));
  const items = (values, html) => values.map((v,i) => lines.length > 1 ? `<span class="chart-item"><span class="chart-key" style="--chart:${lines[i].color}">${lines[i].label}</span> <b>${html(v)}</b></span>` : `<b>${html(v)}</b>`).join(' ');
  const keys = lines[0].points.filter(p => p[1] !== null);
  const heldAt = t => keys.findLast(p => p[0] <= t)?.[0] ?? keys[0][0];
  let width = 0, clear = () => {}, updateTime;
  if (axis === AXES.hour) {
    setInterval(() => updateTime?.(), 60000);
    document.addEventListener('visibilitychange', () => updateTime?.());
  }
  const zoom = (from, to) => { start = from; end = to; width = 0; draw(); };
  const zoomed = () => start !== data.start || end !== data.end;

  function draw() {
    const size = Math.floor(wrap.clientWidth);
    if (size === width || size < 120) return;
    width = size;
    // A zoomed window starts with whatever value was held at its left edge.
    const visible = l => {
      const held = l.points.findLast(p => p[0] <= start);
      return [...(held ? [[start, held[1]]] : []), ...l.points.filter(p => p[0] > start && p[0] <= end)];
    };
    const values = lines.flatMap(l => visible(l).map(p => p[1])).filter(v => v !== null);
    if (!values.length) { wrap.innerHTML = '<p class="empty">No data yet.</p>'; return; }
    const height = data.height && width >= 400 ? data.height : width < 400 ? 176 : 212, top = data.showTime ? 26 : 11, left = 43, right = width-12, bottom = height-22;
    const min = Math.min(...values, ...(data.zero ? [0] : [])), max = Math.max(...values, ...(data.zero ? [0] : []));
    const target = (max-min)/3 || 10;
    const power = 10**Math.floor(Math.log10(target));
    let step = [1,2,2.5,5,10].map(n=>n*power).find(n=>n>=target);
    if (values.every(Number.isInteger)) step = Math.max(1, Math.ceil(step));
    const lo = Math.floor(min/step)*step, hi = Math.max(lo+step, Math.ceil(max/step)*step);
    const x = t => left+(right-left)*(t-start)/(end-start);
    // The right edge is the next midnight, which has no daily point; it belongs to the last day.
    const time = px => Math.min(start+(px-left)/(right-left)*(end-start), daily ? end-1 : Infinity);
    const y = v => bottom-(bottom-top)*(v-lo)/(hi-lo);
    let svg = `<svg class="hover-svg" viewBox="0 0 ${width} ${height}" tabindex="0" role="group" aria-label="${data.name}. Use left and right arrows to inspect points.">`;
    for (let i=0; i<=Math.round((hi-lo)/step); i++) {
      const v = lo+i*step;
      svg += `<path class="${v===0?'hover-zero':'hover-grid'}" d="M${left},${y(v)}H${right}"/><text x="${left-6}" y="${y(v)+3}" text-anchor="end">${compact.format(v)}${unit === '%' ? '%' : ''}</text>`;
    }
    if (data.grid) for (let i = 1; i < 8; i++) svg += `<path class="hover-grid" d="M${left+(right-left)*i/8},${top}V${bottom}"/>`;
    const events = chartEvents(data.events ?? [],start,end,x);
    for (const {left:a,right:b} of events) {
      svg += a === b ? `<path class="event-point" d="M${a},${top}V${bottom}"/>`
        : `<rect class="event-band" x="${a}" y="${top}" width="${b-a}" height="${bottom-top}"/><path class="event-edge" d="M${a},${top}H${b}"/>`;
    }
    let labels;
    if (axis) {
      labels = data.axis.ticks.filter((_,i,all) => width >= 440 || i%2 === 0 || i === all.length-1).map(([at,text]) => [x(at),text]);
    } else if (daily) {
      const days = Array.from({length:Math.round((end-start)/day)}, (_,i) => start+i*day);
      const every = Math.ceil(days.length/(width<440?4:7)), lastX = x(days.at(-1)+day/2);
      labels = days.map((t,i) => [x(t+day/2), t === Math.floor(now/day)*day ? 'Today' : date.format(t), i])
        .filter(([px,,i]) => i === days.length-1 || (lastX-px >= 49 && i%every === 0));
    } else if (data.grid && !zoomed()) {
      const divisions = width >= 485 ? 8 : 4;
      labels = Array.from({length:divisions+1},(_,i)=>[left+(right-left)*i/divisions, date.format(start+(end-start)*i/divisions)]);
    } else if (zoomed()) {
      labels = [[left, stamp(start)], [x((start+end)/2), stamp((start+end)/2)], [right, stamp(end)]];
    } else {
      const span = end-start, unitMs = span <= 2*day ? 3_600_000 : day, ago = ms => `${ms/unitMs}${unitMs === day ? 'd' : 'h'} ago`;
      labels = [[left, ago(Math.round(span/unitMs)*unitMs)], ...(Number.isInteger(span/2/unitMs) ? [[x(start+span/2), ago(span/2)]] : []), [right, 'Now']];
    }
    const anchor = px => px<left+24 ? 'start' : px>right-25 ? 'end' : 'middle';
    for (const [px,text] of labels) svg += `<text x="${px}" y="${height-4}" text-anchor="${anchor(px)}">${text}</text>`;
    for (const line of lines) {
      let path = '', area = '', run = '', from;
      for (const [at,v] of [...visible(line), [end,null]]) {
        if (v !== null) {
          if (!run) from = x(at);
          run += run ? `H${x(at)}V${y(v)}` : `M${from},${y(v)}`;
        } else if (run) {
          run += `H${x(at)}`;
          path += run; area += `${run}V${y(0)}H${from}Z`; run = '';
        }
      }
      if (path && data.fill) svg += `<path class="hover-area" d="${area}"/>`;
      if (path) svg += `<path class="hover-line" d="${path}"${line.color ? ` style="--chart:${line.color}"` : ''}/>`;
    }
    if (axis === AXES.hour) svg += '<g class="marker current-hour"></g>';
    if (data.steps) {
      const rate = rateP75(data.steps.filter(s => s.from >= start && s.to <= end));
      if (rate !== null) svg += `<g class="marker"><line x1="${left}" x2="${right}" y1="${y(rate)}" y2="${y(rate)}"/></g>`;
      const avg = windowValue(lines[0].points, start, end, false, measure);
      const summary = rate === null ? '' : `p75: <b class="gain">${withUnit(number(rate))}</b>`;
      scope.querySelector('.rate-summary').innerHTML = zoomed() ? `<b>${formatWindow(avg)}</b>${summary ? ' · '+summary : ''}` : (summary || 'No steady training in this window.');
    }
    const dots = lines.map(l => `<circle class="hover-dot" r="3.6"${l.color ? ` style="--dot:${l.color}"` : ''}/>`).join('');
    wrap.innerHTML = svg + `<rect class="hover-range" y="${top}" height="${bottom-top}" visibility="hidden"/><g class="hover-marker" visibility="hidden"><line class="hover-guide" y1="${top}" y2="${bottom}"/>${dots}</g><rect class="hover-hit" x="${left}" y="${top}" width="${right-left}" height="${bottom-top}"/></svg>`;
    const plot = wrap.querySelector('svg');
    if (axis === AXES.hour) {
      const current = plot.querySelector('.current-hour');
      updateTime = () => {
        const time = Date.now(), px = x(time % day / 3600000);
        const text = data.showTime ? `<text x="${px}" y="${top-10}" text-anchor="${anchor(px)}">Now ${clock.format(time)}</text>` : '';
        current.innerHTML = `<line x1="${px}" x2="${px}" y1="${top}" y2="${bottom}"/>${text}`;
      };
      updateTime();
    }
    const marker = plot.querySelector('.hover-marker'), guide = marker.querySelector('line'), circles = [...marker.querySelectorAll('circle')];
    const range = plot.querySelector('.hover-range'), hit = plot.querySelector('.hover-hit');
    for (const note of events) {
      const entry = document.createElement('div');
      entry.className = 'chart-event';
      entry.style.setProperty('--at', (note.left+note.right)/2+'px');
      entry.innerHTML = `<button type="button"></button><span><b>${note.when}</b><br></span>`;
      const button = entry.querySelector('button');
      button.setAttribute('aria-label', note.when+': '+note.text);
      button.onclick = () => button.focus();
      entry.querySelector('span').append(note.text);
      wrap.append(entry);
      note.button = button;
    }
    function highlight(px) {
      for (const {left,right,button} of events) {
        button.classList.toggle('active', px !== null && Math.abs(px-(left+right)/2) <= Math.max(7,(right-left)/2));
      }
    }
    let pinned = false, active = -1, gesture = null;
    clear = () => {
      highlight(null);
      marker.setAttribute('visibility','hidden');
      marker.removeAttribute('data-pinned');
      range.setAttribute('visibility','hidden');
      readout.textContent = status.textContent = '';
      pinned = false; active = -1; gesture = null;
    };
    clear();
    function show(px, announce = false) {
      highlight(px);
      const t = time(px);
      const values = lines.map(l => valueAt(l.points, t, daily));
      const when = axis ? axis.one(heldAt(t), data.axis.total) : daily ? date.format(t) : `${date.format(t)} ${clock.format(t)} UTC`;
      active = keys.findLastIndex(p => p[0] <= t);
      range.setAttribute('visibility','hidden');
      marker.setAttribute('visibility','visible');
      for (const attr of ['x1','x2']) guide.setAttribute(attr,px);
      values.forEach((v,i) => {
        circles[i].setAttribute('cx',px); circles[i].setAttribute('cy',y(v ?? lo));
        circles[i].setAttribute('visibility',v===null?'hidden':'inherit');
      });
      marker.toggleAttribute('data-pinned',pinned);
      readout.innerHTML = `${when} · ${items(values, format)}${data.suffix ?? ''}`;
      if (announce) status.textContent = readout.textContent;
    }
    function showRange(a, b, announce = false) {
      highlight(null);
      const from = time(Math.min(a,b)), to = time(Math.max(a,b));
      const values = lines.map(l => windowValue(l.points, from, to, daily, measure));
      const length = axis ? axis.range(heldAt(from), heldAt(to), data.axis.total) : windowLength(from, to, daily, measure);
      const sameDay = Math.floor(from/day) === Math.floor(to/day);
      const fromLabel = daily ? date.format(from) : `${date.format(from)} ${clock.format(from)}`;
      const toLabel = daily ? date.format(to) : `${sameDay ? '' : date.format(to)+' '}${clock.format(to)}`;
      marker.setAttribute('visibility','hidden');
      range.setAttribute('x',Math.min(a,b)); range.setAttribute('width',Math.abs(b-a));
      range.setAttribute('visibility','visible');
      // A suffixed value is a share of the labelled players, so it reads label first like a single point.
      if (data.distinct) {
        const total = distinctAccounts(data.distinct, from, to);
        readout.innerHTML = `${fromLabel}–${toLabel} UTC · <b>${total === null ? 'Incomplete coverage' : count.format(total)+' distinct accounts'}</b>`;
      }
      else if (data.suffix) readout.innerHTML = `${length} · ${items(values, format)}${data.suffix}`;
      else readout.innerHTML = `<span class="hover-window" title="${fromLabel}–${toLabel} UTC">${items(values, formatWindow)} <span class="chart-item">${length === '<1m' ? '&lt;1m' : length}</span></span>`;
      if (announce) status.textContent = axis || data.distinct ? readout.textContent : `${fromLabel} to ${toLabel} UTC, ${readout.textContent}`;
    }
    function pointerX(event) {
      const bounds = plot.getBoundingClientRect();
      return Math.max(left,Math.min(right,(event.clientX-bounds.left)/bounds.width*width));
    }
    hit.addEventListener('pointerdown', event => {
      if (gesture || !event.isPrimary || event.button!==0) return;
      gesture = {id:event.pointerId,x:pointerX(event),clientX:event.clientX,drag:false};
      hit.setPointerCapture(event.pointerId);
    });
    hit.addEventListener('pointermove', event => {
      const px = pointerX(event);
      if (gesture?.id===event.pointerId) {
        gesture.drag ||= Math.abs(event.clientX-gesture.clientX)>=5;
        if (gesture.drag) showRange(gesture.x,px);
      } else if (!pinned && event.pointerType!=='touch') {
        show(px);
      }
    });
    hit.addEventListener('pointerup', event => {
      if (gesture?.id!==event.pointerId) return;
      const {drag,x:from,clientX} = gesture;
      gesture = null;
      const px = pointerX(event);
      const to = time(Math.max(from,px));
      if (drag || Math.abs(event.clientX-clientX)>=5) {
        if (data.zoom && from !== px && lines.some(l => valueAt(l.points, to, daily) !== null)) zoom(time(Math.min(from,px)), to);
        else { pinned = true; showRange(from,px,true); }
      }
      else if (zoomed()) zoom(data.start, data.end);
      else if (pinned && event.pointerType==='touch') clear();
      else { pinned = !pinned; show(px,true); }
    });
    hit.addEventListener('pointerleave', () => { if (!pinned && !gesture) clear(); });
    hit.addEventListener('lostpointercapture', event => { if (gesture?.id===event.pointerId) clear(); });
    let anchorIndex = null;
    plot.addEventListener('keydown', event => {
      if (event.key === 'Escape') { anchorIndex = null; if (zoomed()) zoom(data.start, data.end); return; }
      if (!['ArrowLeft','ArrowRight','Home','End'].includes(event.key) || !keys.length) return;
      event.preventDefault();
      const index = event.key==='Home' ? 0 : event.key==='End' ? keys.length-1 : active < 0
        ? (event.key==='ArrowLeft'?keys.length-1:0)
        : Math.max(0,Math.min(keys.length-1,active+(event.key==='ArrowLeft'?-1:1)));
      if (event.shiftKey && data.distinct && active >= 0) {
        anchorIndex ??= active;
        active = index;
        showRange(x(keys[anchorIndex][0]+day/2), x(keys[active][0]+day/2),true);
      } else {
        anchorIndex = null;
        show(Math.max(left,Math.min(right,x(keys[index][0]+(daily ? day/2 : 0)))),true);
      }
    });
    plot.addEventListener('blur', () => { if (!pinned) clear(); });
  }
  document.addEventListener('pointerdown', event=>{ if (!wrap.contains(event.target) || !event.target.closest('.hover-hit')) clear(); });
  document.addEventListener('keydown', event=>{ if (event.key==='Escape') { clear(); wrap.querySelector('.chart-event button:focus')?.blur(); } });
  new ResizeObserver(draw).observe(wrap);
  draw();
}

for (const wrap of globalThis.document?.querySelectorAll('.hover-plot') ?? []) render(wrap, JSON.parse(wrap.dataset.chart));
