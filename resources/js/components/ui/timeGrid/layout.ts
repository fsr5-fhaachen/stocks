/**
 * Lanes of overlapping blocks in one column of UiTimeGrid, like a day of a calendar app: blocks
 * sorted by start (longer first), groups of blocks that overlap one another (also over a third
 * one), inside a group the first lane whose last block ended before. Every block of a group gets
 * the width of the column divided by the lanes of its group.
 */
export type LaneBlock = { id: number | string; start: number; end: number };

export type LanePlace = { lane: number; lanes: number };

export const layoutLanes = (
  blocks: LaneBlock[],
): Map<LaneBlock["id"], LanePlace> => {
  const sorted = [...blocks].sort(
    (a, b) => a.start - b.start || b.end - b.start - (a.end - a.start),
  );
  const places = new Map<LaneBlock["id"], LanePlace>();
  let group: { block: LaneBlock; lane: number }[] = [];
  let laneEnds: number[] = [];
  let groupEnd = -Infinity;

  const closeGroup = () => {
    for (const entry of group) {
      places.set(entry.block.id, { lane: entry.lane, lanes: laneEnds.length });
    }
    group = [];
    laneEnds = [];
  };

  for (const block of sorted) {
    if (block.start >= groupEnd) {
      closeGroup();
    }
    let lane = laneEnds.findIndex((end) => end <= block.start);
    if (lane === -1) {
      lane = laneEnds.length;
      laneEnds.push(block.end);
    } else {
      laneEnds[lane] = block.end;
    }
    group.push({ block, lane });
    groupEnd = Math.max(
      block.start >= groupEnd ? block.end : groupEnd,
      block.end,
    );
  }
  closeGroup();

  return places;
};

/**
 * Wall clock minute of a day as "HH:MM" (1560 is "02:00" of the next day).
 */
export const clock = (minute: number): string => {
  const inDay = ((minute % 1440) + 1440) % 1440;
  return `${String(Math.floor(inDay / 60)).padStart(2, "0")}:${String(inDay % 60).padStart(2, "0")}`;
};

/**
 * Snap a minute to the grid of slots that starts at "origin".
 */
export const snap = (minute: number, origin: number, step: number): number =>
  origin + Math.round((minute - origin) / step) * step;
