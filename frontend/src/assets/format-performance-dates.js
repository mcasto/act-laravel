import { format } from "date-fns";

// Lists every performance date, naming the month once per month:
// "Feb 19, 20, 21" or "Feb 26, 27; Mar 5". A day with more than one
// performance gets a count: "Feb 19 (2), 20".
export default function formatPerformanceDates(dates) {
  const months = new Map();

  for (const date of [...dates].sort((a, b) => a - b)) {
    const key = format(date, "yyyy-MM");
    if (!months.has(key)) {
      months.set(key, { name: format(date, "MMM"), days: new Map() });
    }
    const { days } = months.get(key);
    const day = format(date, "d");
    days.set(day, (days.get(day) ?? 0) + 1);
  }

  return [...months.values()]
    .map(({ name, days }) => {
      const list = [...days].map(([day, count]) =>
        count > 1 ? `${day} (${count})` : day,
      );
      return `${name} ${list.join(", ")}`;
    })
    .join("; ");
}
