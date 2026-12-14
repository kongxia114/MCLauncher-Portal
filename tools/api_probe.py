#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
MCLauncherUpdated JSON API 测试脚本。

只使用 Python 标准库，不需要 pip 安装依赖。

常用：
    python tools/api_probe.py
    python tools/api_probe.py --program mclauncher
    python tools/api_probe.py --max-versions 20 --save-dir api_dump

如果站点已经开启 API Key：
    python tools/api_probe.py --api-key 你的KEY
或先设置环境变量 MC_API_KEY。
"""

from __future__ import annotations

import argparse
import json
import os
import sys
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path
from typing import Any

DEFAULT_BASE = "https://www.redstonestudio.top"
EXPECTED_PLATFORMS = [
    "windows-x64",
    "windows-arm64",
    "linux-x64",
    "linux-arm64",
]
PLATFORM_LABELS = {
    "windows-x64": "Windows x64",
    "windows-arm64": "Windows ARM64",
    "linux-x64": "Linux x64",
    "linux-arm64": "Linux ARM64",
}


class ApiError(Exception):
    def __init__(self, status: int, message: str, body: str = "") -> None:
        super().__init__(message)
        self.status = status
        self.message = message
        self.body = body


def fetch_json(base_url: str, path: str, api_key: str, timeout: float) -> tuple[dict[str, Any], str]:
    url = base_url.rstrip("/") + path
    headers = {
        "Accept": "application/json",
        "User-Agent": "MCLauncherUpdated-API-Probe/1.0",
    }
    if api_key:
        headers["X-API-Key"] = api_key

    request = urllib.request.Request(url, headers=headers, method="GET")
    try:
        with urllib.request.urlopen(request, timeout=timeout) as response:
            raw = response.read().decode("utf-8", errors="replace")
    except urllib.error.HTTPError as exc:
        raw = exc.read().decode("utf-8", errors="replace")
        message = f"HTTP {exc.code}"
        try:
            payload = json.loads(raw)
            if isinstance(payload, dict) and payload.get("error"):
                message += f": {payload['error']}"
        except json.JSONDecodeError:
            if raw.strip():
                message += f": {raw.strip()[:200]}"
        raise ApiError(exc.code, message, raw) from exc
    except urllib.error.URLError as exc:
        raise ApiError(0, f"网络请求失败: {exc.reason}") from exc
    except TimeoutError as exc:
        raise ApiError(0, f"请求超时（{timeout:g} 秒）") from exc

    try:
        payload = json.loads(raw)
    except json.JSONDecodeError as exc:
        raise ApiError(0, f"返回内容不是 JSON: {raw[:200]}", raw) from exc
    if not isinstance(payload, dict):
        raise ApiError(0, "JSON 顶层不是对象", raw)
    if payload.get("ok") is not True:
        raise ApiError(0, f"API 返回失败: {payload.get('error', 'ok != true')}", raw)
    return payload, raw


def save_json(save_dir: Path, filename: str, payload: dict[str, Any]) -> Path:
    save_dir.mkdir(parents=True, exist_ok=True)
    target = save_dir / filename
    target.write_text(
        json.dumps(payload, ensure_ascii=False, indent=2) + "\n",
        encoding="utf-8",
    )
    return target


def format_size(size: int) -> str:
    if size <= 0:
        return "0 B"
    units = ["B", "KB", "MB", "GB"]
    value = float(size)
    index = 0
    while value >= 1024 and index < len(units) - 1:
        value /= 1024
        index += 1
    return f"{int(value)} B" if index == 0 else f"{value:.1f} {units[index]}"


def print_program_list(programs: list[dict[str, Any]]) -> None:
    print(f"\n程序列表（{len(programs)} 个）：")
    if not programs:
        print("  （空）")
        return
    for index, program in enumerate(programs, 1):
        publisher = program.get("publisher") or {}
        username = publisher.get("username") or "?"
        print(
            f"  {index}. {program.get('name', '?')} "
            f"[{program.get('slug', '?')}] "
            f"发布者 @{username} | 最新 {program.get('latest_version') or '-'} "
            f"| {program.get('download_count', 0)} 次下载"
        )
        if program.get("description"):
            print(f"      {program['description']}")


def print_program_detail(detail: dict[str, Any], max_versions: int) -> list[str]:
    warnings: list[str] = []
    program = detail.get("program") or {}
    versions = detail.get("versions") or []
    if not isinstance(versions, list):
        warnings.append("versions 不是数组")
        versions = []
    latest = detail.get("latest")
    publisher = program.get("publisher") or {}

    print(f"\n=== {program.get('name', '?')} ({program.get('slug', '?')}) ===")
    print(f"发布者: @{publisher.get('username', '?')} ({publisher.get('nickname', '')})")
    if program.get("description"):
        print(f"介绍: {program['description']}")
    print(f"版本数: {len(versions)}")

    if latest:
        print(
            f"latest: {latest.get('version')} "
            f"[{latest.get('channel')}] {latest.get('released_at') or '-'}"
        )
        platforms = latest.get("platforms") or []
        platform_keys = {p.get("platform") for p in platforms if isinstance(p, dict)}
        missing_platforms = [key for key in EXPECTED_PLATFORMS if key not in platform_keys]
        if missing_platforms:
            warnings.append(f"latest 缺少平台: {', '.join(missing_platforms)}")
        for platform in platforms:
            if not isinstance(platform, dict):
                continue
            label = platform.get("label") or PLATFORM_LABELS.get(platform.get("platform"), "?")
            if platform.get("available") and isinstance(platform.get("asset"), dict):
                asset = platform["asset"]
                sha = asset.get("sha256") or "-"
                print(
                    f"  [有] {label}: {asset.get('file_name', '?')} "
                    f"({format_size(int(asset.get('size') or 0))}) sha256={sha}"
                )
            else:
                print(f"  [无] {label}")
    else:
        print("latest: 暂无")

    print(f"版本列表（显示前 {min(len(versions), max_versions)} 个）：")
    for version in versions[:max_versions]:
        if not isinstance(version, dict):
            continue
        available = []
        platforms = version.get("platforms") or []
        for platform in platforms:
            if isinstance(platform, dict) and platform.get("available"):
                label = platform.get("label") or PLATFORM_LABELS.get(platform.get("platform"), "?")
                available.append(label)
        print(
            f"  {version.get('version', '?'):<12} "
            f"{version.get('channel', '?'):<7} "
            f"{version.get('released_at') or '-':<12} "
            f"可用: {', '.join(available) or '无'}"
        )
        if len(platforms) != len(EXPECTED_PLATFORMS):
            warnings.append(
                f"版本 {version.get('version', '?')} 平台数量 {len(platforms)} != {len(EXPECTED_PLATFORMS)}"
            )
    if len(versions) > max_versions:
        print(f"  ... 还有 {len(versions) - max_versions} 个版本，使用 --max-versions 查看")
    return warnings


def parse_args() -> argparse.Namespace:
    parser = argparse.ArgumentParser(
        description="测试 MCLauncherUpdated 的 JSON API，不下载二进制文件。",
    )
    parser.add_argument(
        "--base-url",
        default=os.environ.get("MC_API_BASE", DEFAULT_BASE),
        help=f"站点根地址，默认 {DEFAULT_BASE}",
    )
    parser.add_argument(
        "--api-key",
        default=os.environ.get("MC_API_KEY", ""),
        help="API Key；也可以设置环境变量 MC_API_KEY",
    )
    parser.add_argument(
        "--program",
        action="append",
        default=[],
        metavar="SLUG",
        help="只测试指定 slug 的程序，可重复传入",
    )
    parser.add_argument(
        "--list-only",
        action="store_true",
        help="只请求程序列表，不请求程序详情",
    )
    parser.add_argument(
        "--max-versions",
        type=int,
        default=5,
        help="每个程序最多显示多少个版本，默认 5",
    )
    parser.add_argument(
        "--save-dir",
        default="",
        help="把接口原始 JSON 保存到指定目录",
    )
    parser.add_argument(
        "--timeout",
        type=float,
        default=20.0,
        help="HTTP 超时秒数，默认 20",
    )
    return parser.parse_args()


def main() -> int:
    try:
        sys.stdout.reconfigure(encoding="utf-8")  # type: ignore[attr-defined]
    except Exception:
        pass

    args = parse_args()
    base_url = args.base_url.strip()
    if not base_url.startswith(("http://", "https://")):
        base_url = "https://" + base_url
    base_url = base_url.rstrip("/")
    api_key = args.api_key.strip()
    max_versions = max(1, args.max_versions)
    save_dir = Path(args.save_dir) if args.save_dir else None

    print(f"站点: {base_url}")
    print(f"API Key: {'已携带' if api_key else '未携带'}")

    try:
        program_list, _ = fetch_json(base_url, "/api/programs.php", api_key, args.timeout)
    except ApiError as exc:
        print(f"获取程序列表失败: {exc.message}")
        if exc.status == 401:
            print("提示：如果站点启用了 JSON API Key，请使用 --api-key 或环境变量 MC_API_KEY。")
        return 1

    programs = program_list.get("programs") or []
    if not isinstance(programs, list):
        print("程序列表格式异常: programs 不是数组")
        return 1
    print_program_list(programs)

    if save_dir is not None:
        target = save_json(save_dir, "programs.json", program_list)
        print(f"\n已保存: {target}")

    if args.list_only:
        return 0

    wanted = set(args.program)
    available_slugs = {p.get("slug") for p in programs if isinstance(p, dict)}
    missing = sorted(wanted - available_slugs)
    if missing:
        print(f"\n未找到程序: {', '.join(missing)}")
    selected = [
        p for p in programs
        if isinstance(p, dict) and (not wanted or p.get("slug") in wanted)
    ]
    if not selected:
        return 0

    failures = 0
    for program in selected:
        slug = program.get("slug")
        if not slug:
            continue
        query = urllib.parse.urlencode({"slug": slug})
        try:
            detail, _ = fetch_json(base_url, f"/api/program.php?{query}", api_key, args.timeout)
        except ApiError as exc:
            failures += 1
            print(f"\n获取 {slug} 详情失败: {exc.message}")
            if exc.status == 401:
                print("提示：如果站点启用了 JSON API Key，请使用 --api-key 或环境变量 MC_API_KEY。")
            continue
        warnings = print_program_detail(detail, max_versions)
        for warning in warnings:
            print(f"  警告: {warning}")
        if save_dir is not None:
            target = save_json(save_dir, f"program-{slug}.json", detail)
            print(f"已保存: {target}")

    if missing or failures:
        return 1
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
