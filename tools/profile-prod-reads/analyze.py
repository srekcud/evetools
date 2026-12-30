#!/usr/bin/env python3
import argparse
import json
import re
import statistics
import sys
from collections import defaultdict
from pathlib import Path

APPLICATION_PREFIX = "App\\"
DRIVER_FRAME = "performRead"
TIMING_WRAPPER_PREFIXES = ("App\\Service\\Timing\\", "App\\Doctrine\\Timing\\")
ARTEFACT_FRAME_PREFIXES = ("App\\Service\\ESI\\TokenManager::", "Symfony\\Component\\HttpClient\\")
FAMILY_SEGMENTS = 3
MINIMUM_REPEATED_STATEMENT_CALLS = 30
SQL_SHARE_WARNING = 0.5
TOP_DEFAULT = 12
SQL_TEXT_WIDTH = 160
SERVER_TIMING_FIELDS = ("total", "sql", "esi", "cache", "hydrate", "gc", "other")


def read_jsonl(path):
    rows = []
    for line in path.read_text().splitlines():
        if line.strip():
            rows.append(json.loads(line))
    return rows


def parse_server_timing(header):
    fields = {}
    for name, duration in re.findall(r"([a-z][a-z-]*);dur=([0-9.]+)", header):
        fields[name] = float(duration)
    queries = re.search(r'sql;dur=[0-9.]+;desc="(\d+) queries"', header)
    fields["sql-queries"] = int(queries.group(1)) if queries else None
    memory = re.search(r'peak-memory;desc="([0-9.]+) MiB"', header)
    fields["peak-memory"] = float(memory.group(1)) if memory else None
    return fields


def parse_collapsed(path, period):
    stacks = []
    for line in path.read_text().splitlines():
        if not line.strip():
            continue
        frames_text, _, count = line.rpartition(" ")
        frames = frames_text.split(";")
        if DRIVER_FRAME in frames:
            frames = frames[frames.index(DRIVER_FRAME) + 1:]
        stacks.append((frames, int(count) * period))
    return stacks


def family_of(frame):
    if "::" in frame:
        frame = frame.split("::", 1)[0]
    parts = frame.split("\\")
    return "\\".join(parts[:FAMILY_SEGMENTS]) if len(parts) > 1 else frame


def is_artefact(frames):
    return any(frame.startswith(ARTEFACT_FRAME_PREFIXES) for frame in frames)


def method_costs(stacks):
    inclusive = defaultdict(float)
    application_own = defaultdict(float)
    family_self = defaultdict(float)
    for frames, milliseconds in stacks:
        for frame in set(frames):
            inclusive[frame] += milliseconds
        application_frames = [frame for frame in frames if frame.startswith(APPLICATION_PREFIX) and not frame.startswith(TIMING_WRAPPER_PREFIXES)]
        if application_frames:
            application_own[application_frames[-1]] += milliseconds
        if frames:
            family_self[family_of(frames[-1])] += milliseconds
    return inclusive, application_own, family_self


def normalize_sql(sql):
    sql = re.sub(r"^SELECT .*? FROM ", "SELECT … FROM ", sql, flags=re.S)
    sql = re.sub(r"'(?:[^']|'')*'", "?", sql)
    sql = re.sub(r"\b\d+\b", "?", sql)
    sql = re.sub(r"IN \((?:\?, )*\?\)", "IN (?…)", sql)
    sql = re.sub(r"\s+", " ", sql).strip()
    return sql[:SQL_TEXT_WIDTH]


def read_statements(path):
    totals = defaultdict(lambda: [0, 0.0])
    if not path.exists():
        return totals
    for line in path.read_text().splitlines():
        calls, milliseconds, sql = line.split("\t", 2)
        entry = totals[normalize_sql(sql)]
        entry[0] += int(calls)
        entry[1] += float(milliseconds)
    return totals


def mean_costs(per_pass_costs):
    merged = defaultdict(float)
    for costs in per_pass_costs:
        for key, value in costs.items():
            merged[key] += value
    count = max(len(per_pass_costs), 1)
    return {key: value / count for key, value in merged.items()}


def top_rows(costs, limit):
    return sorted(costs.items(), key=lambda item: item[1], reverse=True)[:limit]


def format_milliseconds(value):
    return f"{value:,.0f}".replace(",", " ")


def table(header, rows):
    lines = ["| " + " | ".join(header) + " |", "|" + "|".join("---" for _ in header) + "|"]
    lines.extend("| " + " | ".join(str(cell) for cell in row) + " |" for row in rows)
    return "\n".join(lines)


class ReadProfile:
    def __init__(self, directory, rows, top):
        self.rows = sorted(rows, key=lambda row: row["pass"])
        self.slug = self.rows[0]["project"]
        self.name = self.rows[0]["projectName"] or "(unnamed)"
        self.read = self.rows[0]["read"]
        self.top = top
        warm = [row for row in self.rows if row["pass"] >= 1] or self.rows
        self.warm = warm
        self.warm_stacks = []
        self.warm_statements = []
        for row in warm:
            stem = f"{self.slug}.{self.read}.pass{row['pass']}"
            self.warm_stacks.append(parse_collapsed(directory / f"{stem}.collapsed", row["periodMilliseconds"]))
            self.warm_statements.append(read_statements(directory / f"{stem}.sql.tsv"))
        costs = [method_costs([(frames, milliseconds) for frames, milliseconds in stacks if not is_artefact(frames)]) for stacks in self.warm_stacks]
        self.inclusive = mean_costs([cost[0] for cost in costs])
        self.application_own = mean_costs([cost[1] for cost in costs])
        self.family_self = mean_costs([cost[2] for cost in costs])
        self.artefact = statistics.mean(sum(milliseconds for frames, milliseconds in stacks if is_artefact(frames)) for stacks in self.warm_stacks)

    def median_wall(self):
        return statistics.median(row["wallMilliseconds"] for row in self.warm)

    def adjusted_wall(self):
        return max(self.median_wall() - self.artefact, 1.0)

    def mean_server_timing(self, field):
        values = [parse_server_timing(row["serverTiming"]).get(field) for row in self.warm]
        values = [value for value in values if value is not None]
        return statistics.mean(values) if values else None

    def statements(self):
        merged = defaultdict(lambda: [0.0, 0.0])
        for statements in self.warm_statements:
            for sql, (calls, milliseconds) in statements.items():
                merged[sql][0] += calls
                merged[sql][1] += milliseconds
        count = max(len(self.warm_statements), 1)
        return {sql: (calls / count, milliseconds / count) for sql, (calls, milliseconds) in merged.items()}

    def top_application_own(self):
        rows = top_rows(self.application_own, 1)
        return rows[0] if rows else ("-", 0.0)

    def passes_section(self):
        rows = []
        for row in self.rows:
            timing = parse_server_timing(row["serverTiming"])
            rows.append([
                row["pass"],
                row["status"],
                format_milliseconds(row["wallMilliseconds"]),
                row["bytes"],
                format_milliseconds(row["samples"] * row["periodMilliseconds"]),
                *("-" if timing.get(field) is None else format_milliseconds(timing[field]) for field in SERVER_TIMING_FIELDS),
                "-" if timing.get("sql-queries") is None else timing["sql-queries"],
                row["peakMemoryMebibytes"],
            ])
        header = ["pass", "HTTP", "wall ms", "bytes", "sampled ms", *SERVER_TIMING_FIELDS, "sql queries", "peak MiB"]
        return table(header, rows)

    def hints(self):
        hints = []
        wall = self.adjusted_wall()
        sql_ms = self.mean_server_timing("sql")
        statement_ms = sum(milliseconds for _, milliseconds in self.statements().values())
        sql_share = (sql_ms if sql_ms is not None else statement_ms) / wall if wall else 0
        if sql_share >= SQL_SHARE_WARNING:
            hints.append(f"SQL is {sql_share:.0%} of the warm wall time: read the statements table first.")
        else:
            hints.append(f"SQL is {sql_share:.0%} of the warm wall time: the cost is PHP, read the App methods table.")
        for sql, (calls, milliseconds) in top_rows({sql: value for sql, value in self.statements().items()}, len(self.statements())):
            if calls >= MINIMUM_REPEATED_STATEMENT_CALLS:
                hints.append(f"Repeated statement ({calls:.0f} calls, {milliseconds:.0f} ms per pass): `{sql}`.")
                break
        method, milliseconds = self.top_application_own()
        if wall and milliseconds / wall >= 0.15:
            hints.append(f"`{method}` holds {milliseconds / wall:.0%} of the wall time as the deepest App frame.")
        return hints

    def render(self):
        wall = self.adjusted_wall()
        lines = [f"## {self.name} ({self.slug}), {self.read}", "", f"Warm passes: {len(self.warm)}, median wall {format_milliseconds(self.median_wall())} ms, of which {format_milliseconds(self.artefact)} ms of ESI network and token refresh (blocked ESI, protocol artefact, removed from the tables below). Shares are against {format_milliseconds(wall)} ms.", "", self.passes_section(), ""]
        lines.append("Indices:")
        lines.extend(f"- {hint}" for hint in self.hints())
        lines.extend(["", f"### App methods, inclusive (mean ms per warm pass, {self.top} first)", ""])
        lines.append(table(["method", "ms", "% wall"], [[f"`{method}`", format_milliseconds(value), f"{value / wall:.0%}"] for method, value in top_rows({m: v for m, v in self.inclusive.items() if m.startswith(APPLICATION_PREFIX) and not m.startswith(TIMING_WRAPPER_PREFIXES)}, self.top)]))
        lines.extend(["", "### App methods, own time (deepest App frame, vendor calls included)", ""])
        lines.append(table(["method", "ms", "% wall"], [[f"`{method}`", format_milliseconds(value), f"{value / wall:.0%}"] for method, value in top_rows(self.application_own, self.top)]))
        lines.extend(["", "### Where the CPU goes (leaf frame by vendor family)", ""])
        lines.append(table(["family", "ms", "% wall"], [[f"`{family}`", format_milliseconds(value), f"{value / wall:.0%}"] for family, value in top_rows(self.family_self, self.top)]))
        statements = self.statements()
        lines.extend(["", "### SQL statements (mean per warm pass; ms known for prepared statements only)", ""])
        by_time = top_rows({sql: value[1] for sql, value in statements.items()}, self.top)
        lines.append(table(["ms", "calls", "statement"], [[format_milliseconds(value), f"{statements[sql][0]:.0f}", f"`{sql}`"] for sql, value in by_time]))
        lines.extend(["", "Most repeated:", ""])
        by_calls = top_rows({sql: value[0] for sql, value in statements.items()}, self.top)
        lines.append(table(["calls", "ms", "statement"], [[f"{value:.0f}", format_milliseconds(statements[sql][1]), f"`{sql}`"] for sql, value in by_calls]))
        return "\n".join(lines)


def comparison_section(profiles, reference_slug, top):
    by_read = defaultdict(list)
    for profile in profiles:
        by_read[profile.read].append(profile)
    sections = []
    for read, candidates in by_read.items():
        if len(candidates) < 2:
            continue
        reference = next((profile for profile in candidates if profile.slug == reference_slug), None) or min(candidates, key=lambda profile: profile.adjusted_wall())
        for profile in candidates:
            if profile is reference:
                continue
            delta = {method: profile.application_own.get(method, 0.0) - reference.application_own.get(method, 0.0) for method in set(profile.application_own) | set(reference.application_own)}
            rows = [[f"`{method}`", format_milliseconds(value), format_milliseconds(profile.application_own.get(method, 0.0)), format_milliseconds(reference.application_own.get(method, 0.0))] for method, value in top_rows(delta, top)]
            sections.append(f"### {read}: {profile.name} ({profile.slug}) against {reference.name} ({reference.slug})\n\nWall without ESI artefacts {format_milliseconds(profile.adjusted_wall())} ms against {format_milliseconds(reference.adjusted_wall())} ms. App methods that grew the most (own time, ms per warm pass):\n\n" + table(["method", "delta ms", "this project", "reference"], rows))
    return "\n\n".join(sections)


def summary_section(profiles):
    rows = []
    for profile in sorted(profiles, key=lambda item: (item.read, -item.adjusted_wall())):
        method, milliseconds = profile.top_application_own()
        queries = profile.mean_server_timing("sql-queries")
        sql_ms = profile.mean_server_timing("sql")
        rows.append([profile.read, f"{profile.name} ({profile.slug})", format_milliseconds(profile.median_wall()), format_milliseconds(profile.artefact), "-" if sql_ms is None else format_milliseconds(sql_ms), "-" if queries is None else f"{queries:.0f}", f"`{method}` {format_milliseconds(milliseconds)} ms"])
    return table(["read", "project", "warm wall ms", "ESI artefact ms", "sql ms", "sql queries", "top own App method"], rows)


def main():
    parser = argparse.ArgumentParser(description="Turn a profile directory written by driver.php into a markdown report")
    parser.add_argument("directory", type=Path)
    parser.add_argument("--top", type=int, default=TOP_DEFAULT)
    parser.add_argument("--reference", default="", help="project slug used as the baseline of the comparison")
    arguments = parser.parse_args()

    summary_path = arguments.directory / "reads.jsonl"
    if not summary_path.exists():
        sys.exit(f"{summary_path} not found")
    grouped = defaultdict(list)
    for row in read_jsonl(summary_path):
        grouped[(row["project"], row["read"])].append(row)
    profiles = [ReadProfile(arguments.directory, rows, arguments.top) for rows in grouped.values()]

    print("# Profile report\n")
    print(f"Directory: `{arguments.directory}`. Warm passes are the passes after the first; the first pass is cold and is only listed.\n")
    print("## Summary\n")
    print(summary_section(profiles))
    comparison = comparison_section(profiles, arguments.reference, arguments.top)
    if comparison:
        print("\n## Comparison between projects\n")
        print(comparison)
    print()
    for profile in sorted(profiles, key=lambda item: (item.read, item.slug)):
        print(profile.render())
        print()


if __name__ == "__main__":
    main()
