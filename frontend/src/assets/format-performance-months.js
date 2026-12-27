import { format } from "date-fns";

// The month(s) a show runs in: "Feb 2027", "Apr/May 2027", or
// "Dec 2026/Jan 2027" when it crosses a year.
export default function formatPerformanceMonths(dates) {
  const years = new Map();

  for (const date of [...dates].sort((a, b) => a - b)) {
    const year = format(date, "y");
    if (!years.has(year)) years.set(year, new Set());
    years.get(year).add(format(date, "MMM"));
  }

  return [...years]
    .map(([year, months]) => `${[...months].join("/")} ${year}`)
    .join("/");
}
