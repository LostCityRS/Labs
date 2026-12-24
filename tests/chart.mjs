import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';

const js = readFileSync(new URL('../public/chart.js', import.meta.url));
const {distinctAccounts, chartEvents, xpSeries, xpRates, rateP75, valueAt, breakGaps, windowValue, windowLength, durationLabel, AXES} = await import('data:text/javascript;base64,' + js.toString('base64'));
const day = 86_400_000;
const start = 10 * day;
const history = {[start]: [[0,2]], [start+day]: [[0,1],[start,1]], [start+2*day]: []};
assert.equal(distinctAccounts(history, start+10, start+3*day-1), 3);
assert.equal(distinctAccounts(history, start+day, start+day+1), 2);
assert.equal(distinctAccounts(history, start, start+3*day), null, 'Missing days cannot be counted as zero');
const average = (from, to) => windowValue([[0,120],[10,60],[40,0]], from, to, false, 'average');
assert.equal(average(0,40), 75, 'Weight rates by time, not by the number of snapshots');
assert.equal(average(5,15), 90);
assert.equal(average(10,50), 45);
assert.equal(average(20,30), 60);
assert.equal(average(41,52), 0);
assert.equal(average(16,16), null);
assert.equal(average(-5,0), null);
const events = [{at:start,until:start+day,text:'Range'}, {at:start+day,text:'Update'}];
const clipped = chartEvents(events,start+day/2,start+2*day,t=>(t-start)/day);
assert.deepEqual(clipped, [
  {left:.5,right:1,when:'11 Jan 00:00 – 12 Jan 00:00 UTC',text:'Range'},
  {left:1,right:1,when:'12 Jan 00:00 UTC',text:'Update'},
]);
assert.deepEqual(chartEvents(events,start+2*day,start+3*day,t=>t), []);
const samples = [[start-2000, 999900], [start-1000, 1000000], [start, 1000500], [start+3000, 1008300], [start+2*day, 1010000]];
const {points, baseline} = xpSeries({samples, start, now:start+day-1, days:0});
assert.equal(baseline, true);
assert.deepEqual(points.map(p => [p.at,p.running]), [[start,500],[start+3000,8300]]);
for (const days of [7,30]) {
  const daily = xpSeries({samples, start, now:start+(days-1)*day+10000, days}).points;
  assert.equal(daily.length, days);
  assert.deepEqual(daily.slice(0,3).map(p => [p.count,p.running]), [[2,8300],[0,8300],[1,10000]]);
  assert.equal(daily.at(-1).running, 10000);
}
assert.equal(xpSeries({samples:samples.slice(-2), start, now:start+6*day, days:7}).points[0].running, 0);
assert.deepEqual(xpSeries({samples:samples.slice(-1), start, now:start+6*day, days:7}).points.slice(0,3).map(p=>p.running), [null,null,0]);

// Updates hold until the next one; nothing is read before the first.
const updates = [[start,50],[start+3000,830]];
assert.equal(valueAt(updates, start-1, false), null);
assert.equal(valueAt(updates, start+2999, false), 50);
assert.equal(valueAt(updates, start+6000, false), 830);
assert.equal(windowValue(updates, start+1000, start+6000, false, 'delta'), 780);
assert.equal(durationLabel((4*60+58)*60_000), '4 hr 58m');
assert.equal(durationLabel(12_000), '<1m');
assert.equal(durationLabel(84*3_600_000+7*60_000), '3d 12 hr');
assert.equal(durationLabel(48*3_600_000), '2d');

// A daily value belongs to its own day only; a missing day is no data, not the previous day.
const days = [[start,5],[start+day,7],[start+3*day,11]];
assert.equal(valueAt(days, start+day+5, true), 7);
assert.equal(valueAt(days, start+2*day+5, true), null);
assert.equal(windowValue(days, start+5, start+3*day+5, true, 'sum'), 23);
assert.equal(windowLength(start+5, start+3*day+5, true, 'sum'), '4d');
assert.equal(windowValue(days, start+5, start+day+5, true, 'delta'), 2);
assert.equal(windowLength(start+5, start+day+5, true, 'delta'), '1d');
assert.equal(windowValue(days, start+5, start+2*day+5, true, 'delta'), null);
const broken = breakGaps([[0,5],[1,7],[4,9]], 1);
assert.deepEqual(broken, [[0,5],[1,7],[2,null],[4,9]]);
assert.equal(valueAt(broken, 3, false), null, 'An unmeasured gap must not hold the previous reading');
// Hour buckets and log-scale ranks read as labels, not times.
assert.equal(AXES.hour.one(9), '09:00 UTC');
assert.equal(AXES.hour.range(6,14), '06:00–14:00 UTC');
const at = rank => Math.log10(rank/12689*100)+2;
assert.equal(AXES.players.one(at(1), 12689), '<b>1 player</b>');
assert.equal(AXES.players.one(at(350), 12689), '<b>350 players</b>');
assert.equal(AXES.players.one(4, 12689), '<b>12,689 players</b>');
assert.equal(AXES.players.range(at(111), at(1177), 12689), '<b>Players 112–1,177</b>');
assert.equal(AXES.players.range(at(1), at(2), 12689), '<b>Player 2</b>');
assert.equal(AXES.players.range(at(1), at(1), 12689), '<b>No players</b>');
const hours = [[0,100],[1,120],[23,90]];
assert.equal(valueAt(hours, 5.5, false), 120);
assert.equal(windowValue(hours, 0.3, 23.9, false, 'delta'), -10);
// Gaps over an hour are mostly offline; p75 is weighted by each gap's length.
const hr = 3_600_000;
const rates = xpRates([[0,0],[hr/2,150000],[hr,150000],[2*hr,450000],[5*hr,480000],[5*hr+hr/4,505000]], hr/2, 6*hr);
assert.deepEqual(rates.map(r => [r.rate, r.steady]), [[0,false],[30000,true],[1000,false],[10000,true]]);
assert.equal(rateP75(rates), 30000);
assert.equal(rateP75([rates[3], {...rates[1], rate:20000}]), 20000);
assert.equal(rateP75(rates.filter(r => !r.steady)), null);
console.log('Charts: XP/hr steady training, hour and player-rank axes, player baselines, UTC buckets, held and daily readings, window sums, changes and durations passed');
