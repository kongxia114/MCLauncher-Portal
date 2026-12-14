#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
MCLauncherUpdated JSON API 测试器（PyQt6 / Qt6）。

运行：
    python tools/api_probe_qt.py
"""

from __future__ import annotations

import json
import os
import sys
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path
from typing import Any

from PyQt6.QtCore import QSize, Qt, QThread, QUrl, pyqtSignal
from PyQt6.QtGui import QColor, QDesktopServices, QFont, QFontMetrics, QPalette
from PyQt6.QtWidgets import (
    QApplication,
    QCheckBox,
    QComboBox,
    QFileDialog,
    QGridLayout,
    QHBoxLayout,
    QLabel,
    QLineEdit,
    QListWidget,
    QListWidgetItem,
    QMainWindow,
    QMessageBox,
    QPlainTextEdit,
    QPushButton,
    QSizePolicy,
    QSplitter,
    QTabWidget,
    QTextBrowser,
    QVBoxLayout,
    QWidget,
)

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

STYLE_SHEET = """
QMainWindow { background: #f6f8fa; }
QWidget { color: #1f2328; }
QLineEdit, QComboBox, QListWidget, QTextBrowser, QPlainTextEdit {
    background: #ffffff;
    border: 1px solid #d0d7de;
    border-radius: 6px;
    padding: 5px 8px;
    selection-background-color: #ddf4ff;
    selection-color: #1f2328;
}
QLineEdit:focus, QComboBox:focus, QListWidget:focus, QTextBrowser:focus, QPlainTextEdit:focus {
    border-color: #0969da;
}
QComboBox QAbstractItemView {
    background: #ffffff;
    color: #1f2328;
    border: 1px solid #d0d7de;
    selection-background-color: #ddf4ff;
    selection-color: #1f2328;
    outline: 0;
}
QComboBox QAbstractItemView::item {
    min-height: 28px;
    padding: 4px 10px;
}
QComboBox QAbstractItemView::item:hover {
    background: #f6f8fa;
}
QPushButton {
    background: #f6f8fa;
    border: 1px solid #d0d7de;
    border-radius: 6px;
    padding: 6px 12px;
}
QPushButton:hover { background: #eef1f4; }
QPushButton:pressed { background: #e5e9ee; }
QPushButton:disabled { color: #8c959f; background: #f6f8fa; }
QPushButton#primaryButton {
    background: #1f883d;
    border-color: #1a7f37;
    color: #ffffff;
    font-weight: 600;
}
QPushButton#primaryButton:hover { background: #1a7f37; }
QPushButton#platformButton {
    text-align: left;
    padding: 0;
    background: #ffffff;
    border-color: #d0d7de;
}
QPushButton#platformButton:hover { background: #f6f8fa; }
QPushButton#platformButton:disabled {
    background: #f6f8fa;
    border-color: #d8dee4;
}
QListWidget::item {
    padding: 9px 10px;
    border-bottom: 1px solid #eaeef2;
}
QListWidget::item:selected {
    background: #ddf4ff;
    color: #1f2328;
}
QTabWidget::pane {
    border: 1px solid #d0d7de;
    border-radius: 6px;
    background: #ffffff;
    top: -1px;
}
QTabBar::tab {
    padding: 7px 14px;
    border: 1px solid transparent;
    border-bottom: 0;
    margin-right: 2px;
}
QTabBar::tab:selected {
    background: #ffffff;
    border-color: #d0d7de;
    border-top-left-radius: 6px;
    border-top-right-radius: 6px;
    color: #0969da;
}
QStatusBar { background: #f6f8fa; color: #59636e; }
"""


class ApiError(Exception):
    def __init__(self, status: int, message: str, body: str = "") -> None:
        super().__init__(message)
        self.status = status
        self.message = message
        self.body = body


def fetch_json(base_url: str, path: str, api_key: str, timeout: float) -> dict[str, Any]:
    url = base_url.rstrip("/") + path
    headers = {
        "Accept": "application/json",
        "User-Agent": "MCLauncherUpdated-API-Probe-Qt/1.0",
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
    return payload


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


class FetchThread(QThread):
    succeeded = pyqtSignal(str, object)
    failed = pyqtSignal(str, int, str)

    def __init__(self, base_url: str, path: str, api_key: str, timeout: float, tag: str) -> None:
        super().__init__()
        self.base_url = base_url
        self.path = path
        self.api_key = api_key
        self.timeout = timeout
        self.tag = tag

    def run(self) -> None:
        try:
            data = fetch_json(self.base_url, self.path, self.api_key, self.timeout)
            self.succeeded.emit(self.tag, data)
        except ApiError as exc:
            self.failed.emit(self.tag, exc.status, exc.message)
        except Exception as exc:  # noqa: BLE001
            self.failed.emit(self.tag, 0, str(exc))


class PlatformButton(QPushButton):
    def __init__(self, title: str, subtitle: str, available: bool, tooltip: str) -> None:
        super().__init__()
        self.setObjectName("platformButton")
        self.setText("")
        self.setEnabled(available)
        self.setToolTip(tooltip)
        self.setMinimumWidth(260)
        self.setFixedHeight(60)
        self.setSizePolicy(QSizePolicy.Policy.Expanding, QSizePolicy.Policy.Fixed)
        self.setCursor(
            Qt.CursorShape.PointingHandCursor if available else Qt.CursorShape.ArrowCursor
        )
        layout = QVBoxLayout(self)
        layout.setContentsMargins(12, 6, 12, 6)
        layout.setSpacing(1)

        color_title = "#1f2328" if available else "#8c959f"
        color_sub = "#59636e" if available else "#8c959f"
        title_label = QLabel(title)
        title_label.setAttribute(Qt.WidgetAttribute.WA_TransparentForMouseEvents, True)
        title_label.setStyleSheet(
            f"font-weight: 600; font-size: 13px; background: transparent; color: {color_title};"
        )
        subtitle_label = QLabel()
        subtitle_label.setAttribute(Qt.WidgetAttribute.WA_TransparentForMouseEvents, True)
        subtitle_label.setTextInteractionFlags(Qt.TextInteractionFlag.NoTextInteraction)
        metrics = QFontMetrics(subtitle_label.font())
        subtitle_label.setText(
            metrics.elidedText(subtitle, Qt.TextElideMode.ElideMiddle, 250)
        )
        subtitle_label.setStyleSheet(
            f"font-size: 11px; background: transparent; color: {color_sub};"
        )
        layout.addWidget(title_label)
        layout.addWidget(subtitle_label)


class MainWindow(QMainWindow):
    def __init__(self) -> None:
        super().__init__()
        self.setWindowTitle("MCLauncherUpdated API 数据测试器")
        self.resize(1220, 780)
        self.setMinimumSize(960, 620)

        self.base_url = ""
        self.api_key = ""
        self.programs: list[dict[str, Any]] = []
        self.detail_cache: dict[str, dict[str, Any]] = {}
        self.current_program: dict[str, Any] | None = None
        self.current_slug: str | None = None
        self.current_detail: dict[str, Any] | None = None
        self.versions: list[dict[str, Any]] = []
        self.threads: list[FetchThread] = []

        self._build_ui()
        self._set_detail_enabled(False)

    # ---------- UI ----------
    def _build_ui(self) -> None:
        central = QWidget()
        root = QVBoxLayout(central)
        root.setContentsMargins(16, 14, 16, 10)
        root.setSpacing(12)

        title = QLabel("API 数据测试器")
        title.setStyleSheet("font-size: 21px; font-weight: 700;")
        subtitle = QLabel("Qt6 · 读取 JSON API · 不下载也不保存程序文件")
        subtitle.setStyleSheet("color: #59636e;")
        root.addWidget(title)
        root.addWidget(subtitle)

        top_row = QHBoxLayout()
        top_row.setSpacing(8)
        site_label = QLabel("站点")
        self.base_edit = QLineEdit(os.environ.get("MC_API_BASE", DEFAULT_BASE))
        self.base_edit.setMinimumWidth(250)
        self.base_edit.returnPressed.connect(self.load_programs)
        key_label = QLabel("API Key")
        self.key_edit = QLineEdit(os.environ.get("MC_API_KEY", ""))
        self.key_edit.setEchoMode(QLineEdit.EchoMode.Password)
        self.key_edit.setPlaceholderText("站点未开启时可留空")
        self.key_edit.returnPressed.connect(self.load_programs)
        self.show_key = QCheckBox("显示")
        self.show_key.toggled.connect(self._toggle_key_echo)
        self.load_button = QPushButton("加载")
        self.load_button.setObjectName("primaryButton")
        self.load_button.clicked.connect(self.load_programs)
        self.save_button = QPushButton("保存 JSON")
        self.save_button.clicked.connect(self.save_json)
        top_row.addWidget(site_label)
        top_row.addWidget(self.base_edit, 1)
        top_row.addWidget(key_label)
        top_row.addWidget(self.key_edit, 1)
        top_row.addWidget(self.show_key)
        top_row.addWidget(self.load_button)
        top_row.addWidget(self.save_button)
        root.addLayout(top_row)

        splitter = QSplitter(Qt.Orientation.Horizontal)
        splitter.setChildrenCollapsible(False)
        splitter.addWidget(self._build_left_panel())
        splitter.addWidget(self._build_right_panel())
        splitter.setStretchFactor(0, 0)
        splitter.setStretchFactor(1, 1)
        splitter.setSizes([315, 865])
        root.addWidget(splitter, 1)

        self.setCentralWidget(central)
        self.statusBar().showMessage("就绪")
        self._clear_program_detail()

    def _build_left_panel(self) -> QWidget:
        panel = QWidget()
        layout = QVBoxLayout(panel)
        layout.setContentsMargins(0, 0, 8, 0)
        layout.setSpacing(8)

        head = QHBoxLayout()
        heading = QLabel("程序")
        heading.setStyleSheet("font-size: 15px; font-weight: 600;")
        self.count_label = QLabel("")
        self.count_label.setStyleSheet("color: #59636e;")
        head.addWidget(heading)
        head.addStretch(1)
        head.addWidget(self.count_label)
        layout.addLayout(head)

        self.search_edit = QLineEdit()
        self.search_edit.setPlaceholderText("搜索程序名称、slug、发布者...")
        self.search_edit.textChanged.connect(self._filter_programs)
        layout.addWidget(self.search_edit)

        self.program_list = QListWidget()
        self.program_list.setWordWrap(True)
        self.program_list.setAlternatingRowColors(False)
        self.program_list.currentItemChanged.connect(self._program_selected)
        layout.addWidget(self.program_list, 1)
        return panel

    def _build_right_panel(self) -> QWidget:
        panel = QWidget()
        layout = QVBoxLayout(panel)
        layout.setContentsMargins(8, 0, 0, 0)
        layout.setSpacing(8)

        self.tabs = QTabWidget()
        layout.addWidget(self.tabs)

        # Program / versions tab
        program_tab = QWidget()
        tab_layout = QVBoxLayout(program_tab)
        tab_layout.setContentsMargins(16, 14, 16, 14)
        tab_layout.setSpacing(8)

        title_row = QHBoxLayout()
        self.program_title = QLabel("请选择左侧程序")
        self.program_title.setWordWrap(True)
        self.program_title.setStyleSheet("font-size: 21px; font-weight: 600;")
        self.page_button = QPushButton("打开程序页面")
        self.page_button.clicked.connect(self.open_program_page)
        self.page_button.setEnabled(False)
        title_row.addWidget(self.program_title, 1)
        title_row.addWidget(self.page_button)
        tab_layout.addLayout(title_row)

        self.program_meta = QLabel("")
        self.program_meta.setStyleSheet("color: #59636e;")
        self.program_desc = QLabel("")
        self.program_desc.setWordWrap(True)
        self.program_desc.setStyleSheet("color: #59636e;")
        self.latest_label = QLabel("")
        self.latest_label.setStyleSheet("font-weight: 600;")
        tab_layout.addWidget(self.program_meta)
        tab_layout.addWidget(self.program_desc)
        tab_layout.addWidget(self.latest_label)

        version_row = QHBoxLayout()
        version_heading = QLabel("版本")
        version_heading.setStyleSheet("font-weight: 600;")
        self.version_combo = QComboBox()
        self.version_combo.setEnabled(False)
        self.version_combo.currentIndexChanged.connect(self._version_changed)
        version_row.addWidget(version_heading)
        version_row.addWidget(self.version_combo, 1)
        tab_layout.addLayout(version_row)

        self.version_title = QLabel("")
        self.version_title.setWordWrap(True)
        self.version_title.setStyleSheet("font-size: 16px; font-weight: 600;")
        self.version_meta = QLabel("")
        self.version_meta.setStyleSheet("color: #59636e;")
        tab_layout.addWidget(self.version_title)
        tab_layout.addWidget(self.version_meta)

        self.notes = QTextBrowser()
        self.notes.setOpenExternalLinks(True)
        self.notes.setPlaceholderText("Release Notes 会显示在这里")
        self.notes.setMinimumHeight(150)
        tab_layout.addWidget(self.notes, 1)

        platform_heading = QLabel("平台下载")
        platform_heading.setStyleSheet("font-weight: 600;")
        tab_layout.addWidget(platform_heading)
        self.platforms_widget = QWidget()
        self.platforms_layout = QGridLayout(self.platforms_widget)
        self.platforms_layout.setContentsMargins(0, 0, 0, 0)
        self.platforms_layout.setHorizontalSpacing(10)
        self.platforms_layout.setVerticalSpacing(10)
        self.platforms_layout.setColumnStretch(0, 1)
        self.platforms_layout.setColumnStretch(1, 1)
        tab_layout.addWidget(self.platforms_widget)

        self.tabs.addTab(program_tab, "程序与版本")

        # Raw JSON tab
        raw_tab = QWidget()
        raw_layout = QVBoxLayout(raw_tab)
        raw_layout.setContentsMargins(12, 10, 12, 12)
        raw_layout.setSpacing(8)
        raw_actions = QHBoxLayout()
        raw_hint = QLabel("API 返回的原始 JSON（当前程序详情）")
        raw_hint.setStyleSheet("color: #59636e;")
        copy_button = QPushButton("复制 JSON")
        copy_button.clicked.connect(self.copy_json)
        raw_actions.addWidget(raw_hint)
        raw_actions.addStretch(1)
        raw_actions.addWidget(copy_button)
        raw_layout.addLayout(raw_actions)
        self.raw_text = QPlainTextEdit()
        self.raw_text.setReadOnly(True)
        self.raw_text.setLineWrapMode(QPlainTextEdit.LineWrapMode.NoWrap)
        self.raw_text.setFont(QFont("Consolas", 10))
        raw_layout.addWidget(self.raw_text, 1)
        self.tabs.addTab(raw_tab, "原始 JSON")

        return panel

    # ---------- Behavior ----------
    def _toggle_key_echo(self, checked: bool) -> None:
        self.key_edit.setEchoMode(
            QLineEdit.EchoMode.Normal if checked else QLineEdit.EchoMode.Password
        )

    def _set_busy(self, busy: bool) -> None:
        self.load_button.setEnabled(not busy)
        self.base_edit.setEnabled(not busy)
        self.key_edit.setEnabled(not busy)
        self.show_key.setEnabled(not busy)
        self.program_list.setEnabled(not busy)

    def current_settings(self) -> tuple[str, str, float]:
        base = self.base_edit.text().strip()
        if not base.startswith(("http://", "https://")):
            base = "https://" + base
        base = base.rstrip("/")
        self.base_edit.setText(base)
        return base, self.key_edit.text().strip(), 20.0

    def load_programs(self) -> None:
        base, api_key, timeout = self.current_settings()
        if not base:
            QMessageBox.warning(self, "缺少站点地址", "请先填写站点地址。")
            return
        self.base_url = base
        self.api_key = api_key
        self.detail_cache.clear()
        self.programs = []
        self.current_program = None
        self.current_slug = None
        self.current_detail = None
        self.versions = []
        self.program_list.clear()
        self.count_label.setText("")
        self._clear_program_detail()
        self._set_busy(True)
        self.statusBar().showMessage("正在加载程序列表...")
        self._start_fetch("/api/programs.php", "list", timeout)

    def _start_fetch(self, path: str, tag: str, timeout: float = 20.0) -> None:
        thread = FetchThread(self.base_url, path, self.api_key, timeout, tag)
        self.threads.append(thread)
        thread.succeeded.connect(self._fetch_succeeded)
        thread.failed.connect(self._fetch_failed)
        thread.start()

    def _fetch_succeeded(self, tag: str, data: object) -> None:
        if not isinstance(data, dict):
            self._fetch_failed(tag, 0, "API 返回的数据格式不正确")
            return
        if tag == "list":
            self._set_busy(False)
            self._apply_program_list(data)
            return
        if tag.startswith("detail:"):
            slug = tag.split(":", 1)[1]
            self.detail_cache[slug] = data
            if slug == self.current_slug:
                self._render_detail(data)

    def _fetch_failed(self, tag: str, status: int, message: str) -> None:
        if tag == "list":
            self._set_busy(False)
            self.statusBar().showMessage("加载失败")
            self._show_error("加载程序列表失败", status, message)
            return
        if tag.startswith("detail:"):
            slug = tag.split(":", 1)[1]
            if slug != self.current_slug:
                return
            self.statusBar().showMessage("加载详情失败")
            self.notes.setPlainText("加载失败：" + message)
            self._show_error("加载程序详情失败", status, message)

    def _show_error(self, title: str, status: int, message: str) -> None:
        text = message
        if status == 401:
            text += "\n\n该站点启用了 JSON API Key，请填写正确的 API Key 后重试。"
        QMessageBox.warning(self, title, text)

    def _apply_program_list(self, data: dict[str, Any]) -> None:
        self.programs = data.get("programs") or []
        self.count_label.setText(f"{len(self.programs)} 个程序")
        self.program_list.clear()
        for program in self.programs:
            if not isinstance(program, dict):
                continue
            publisher = program.get("publisher") or {}
            username = publisher.get("username") or "?"
            latest = program.get("latest_version") or "暂无版本"
            item = QListWidgetItem(
                f"{program.get('name', '?')}\n"
                f"@{username}  ·  最新 {latest}  ·  {program.get('download_count', 0)} 次下载"
            )
            item.setData(Qt.ItemDataRole.UserRole, program)
            item.setToolTip(
                f"slug: {program.get('slug', '?')}\n"
                f"{program.get('description') or '暂无介绍'}"
            )
            item.setSizeHint(QSize(0, 56))
            self.program_list.addItem(item)
        self.statusBar().showMessage(f"已加载 {len(self.programs)} 个程序")
        if self.program_list.count():
            self.program_list.setCurrentRow(0)
        else:
            self._clear_program_detail()

    def _filter_programs(self) -> None:
        needle = self.search_edit.text().strip().lower()
        for index in range(self.program_list.count()):
            item = self.program_list.item(index)
            program = item.data(Qt.ItemDataRole.UserRole) or {}
            publisher = (program.get("publisher") or {}).get("username") or ""
            text = " ".join(
                [
                    str(program.get("name") or ""),
                    str(program.get("slug") or ""),
                    str(program.get("description") or ""),
                    str(publisher),
                ]
            ).lower()
            item.setHidden(bool(needle) and needle not in text)

    def _program_selected(self, current: QListWidgetItem | None, _previous: QListWidgetItem | None) -> None:
        if current is None:
            return
        program = current.data(Qt.ItemDataRole.UserRole)
        if not isinstance(program, dict):
            return
        self._select_program(program)

    def _select_program(self, program: dict[str, Any]) -> None:
        self.current_program = program
        self.current_slug = str(program.get("slug") or "")
        self.current_detail = None
        self.versions = []
        self._update_program_header(program, None)
        self._clear_version_controls()
        self.raw_text.clear()
        if not self.current_slug:
            return
        self.notes.setPlainText("正在加载版本信息...")
        self.version_combo.setEnabled(False)
        if self.current_slug in self.detail_cache:
            self._render_detail(self.detail_cache[self.current_slug])
            return
        self.statusBar().showMessage(f"正在加载 {self.current_slug} 的版本信息...")
        query = urllib.parse.urlencode({"slug": self.current_slug})
        self._start_fetch(f"/api/program.php?{query}", f"detail:{self.current_slug}")

    def _update_program_header(self, program: dict[str, Any], detail: dict[str, Any] | None) -> None:
        program_info = detail.get("program") if detail else program
        if not isinstance(program_info, dict):
            program_info = program
        publisher = program_info.get("publisher") or {}
        username = publisher.get("username") or "?"
        nickname = publisher.get("nickname") or ""
        self.program_title.setText(str(program_info.get("name") or "?"))
        meta = [f"发布者 @{username}"]
        if nickname and nickname != username:
            meta.append(nickname)
        if program_info.get("language"):
            meta.append(f"语言 {program_info['language']}")
        if program_info.get("page_url"):
            self.page_button.setEnabled(True)
        else:
            self.page_button.setEnabled(False)
        self.program_meta.setText("  ·  ".join(meta))
        self.program_desc.setText(str(program_info.get("description") or "暂无介绍"))
        latest = detail.get("latest") if detail else None
        if latest:
            self.latest_label.setText(
                f"最新版本：{latest.get('version', '?')} "
                f"[{latest.get('channel', '?')}] {latest.get('released_at') or '-'}"
            )
        elif program_info.get("latest_version"):
            self.latest_label.setText(
                f"最新版本：{program_info.get('latest_version')} "
                f"{program_info.get('latest_date') or ''}"
            )
        else:
            self.latest_label.setText("最新版本：暂无")

    def _render_detail(self, detail: dict[str, Any]) -> None:
        self.current_detail = detail
        program_info = detail.get("program") or {}
        if isinstance(program_info, dict):
            self._update_program_header(program_info, detail)
        self.raw_text.setPlainText(json.dumps(detail, ensure_ascii=False, indent=2))
        versions = detail.get("versions") or []
        if not isinstance(versions, list):
            versions = []
        self.versions = versions
        self.version_combo.blockSignals(True)
        self.version_combo.clear()
        for version in versions:
            if not isinstance(version, dict):
                continue
            channel = "正式版" if version.get("channel") == "stable" else "测试版"
            self.version_combo.addItem(
                f"{version.get('version', '?')}  ·  {channel}  ·  {version.get('released_at') or '-'}"
            )
        target_version = None
        latest = detail.get("latest")
        if isinstance(latest, dict):
            target_version = latest.get("version")
        target_index = 0
        for index in range(self.version_combo.count()):
            if target_version and self.version_combo.itemText(index).startswith(str(target_version) + "  "):
                target_index = index
                break
        if self.version_combo.count():
            self.version_combo.setCurrentIndex(target_index)
        self.version_combo.blockSignals(False)
        self.version_combo.setEnabled(self.version_combo.count() > 0)
        if self.version_combo.count():
            self._render_version(self.version_combo.currentIndex())
        else:
            self._clear_version_controls()
            self.notes.setPlainText("该程序还没有发布版本。")
        self.statusBar().showMessage(f"已加载 {program_info.get('name', self.current_slug)} 的版本信息")

    def _version_changed(self, index: int) -> None:
        self._render_version(index)

    def _render_version(self, index: int) -> None:
        if index < 0 or index >= len(self.versions):
            self._clear_version_controls()
            return
        version = self.versions[index]
        self.version_title.setText(
            str(version.get("title") or f"版本 {version.get('version', '?')}")
        )
        channel = "正式版" if version.get("channel") == "stable" else "测试版"
        self.version_meta.setText(
            f"{version.get('version', '?')}  ·  {channel}  ·  {version.get('released_at') or '-'}"
        )
        notes = str(version.get("notes") or "").strip()
        if notes:
            self.notes.setMarkdown(notes)
        else:
            self.notes.setPlainText("暂无更新说明")
        self._clear_platforms()
        platforms = version.get("platforms") or []
        platform_map = {
            p.get("platform"): p for p in platforms if isinstance(p, dict)
        }
        ordered = []
        for platform_key in EXPECTED_PLATFORMS:
            platform = platform_map.get(platform_key) or {
                "platform": platform_key,
                "label": PLATFORM_LABELS.get(platform_key, platform_key),
                "available": False,
            }
            ordered.append(platform)
        for index, platform in enumerate(ordered):
            platform_key = str(platform.get("platform") or "")
            label = str(platform.get("label") or PLATFORM_LABELS.get(platform_key, platform_key))
            asset = platform.get("asset") if isinstance(platform.get("asset"), dict) else None
            available = bool(platform.get("available")) and asset is not None
            if available:
                title = str(asset.get("label") or label)
                file_name = str(asset.get("file_name") or "")
                size = format_size(int(asset.get("size") or 0))
                subtitle = "  ·  ".join([part for part in [file_name, size] if part])
                url = str(asset.get("download_url") or asset.get("url") or "")
                tooltip = (
                    f"平台: {label}\n"
                    f"文件: {file_name}\n"
                    f"大小: {size}\n"
                    f"SHA-256: {asset.get('sha256') or '-'}\n"
                    f"直链: {asset.get('url') or '-'}\n"
                    f"下载页: {url}"
                )
            else:
                title = label
                subtitle = "暂未提供"
                url = ""
                tooltip = f"{label} 暂无下载资源"
            button = PlatformButton(title, subtitle, available, tooltip)
            if available and url:
                button.clicked.connect(
                    lambda _checked=False, target=url: self.open_url(target)
                )
            self.platforms_layout.addWidget(button, index // 2, index % 2)

    def _clear_platforms(self) -> None:
        while self.platforms_layout.count():
            item = self.platforms_layout.takeAt(0)
            widget = item.widget()
            if widget is not None:
                widget.deleteLater()

    def _clear_version_controls(self) -> None:
        self.version_combo.blockSignals(True)
        self.version_combo.clear()
        self.version_combo.setEnabled(False)
        self.version_combo.blockSignals(False)
        self.version_title.setText("")
        self.version_meta.setText("")
        self.notes.setPlainText("")
        self._clear_platforms()

    def _clear_program_detail(self) -> None:
        self.program_title.setText("请选择左侧程序")
        self.program_meta.setText("")
        self.program_desc.setText("")
        self.latest_label.setText("")
        self.page_button.setEnabled(False)
        self.raw_text.clear()
        self._clear_version_controls()
        self.notes.setPlainText("")

    def _set_detail_enabled(self, enabled: bool) -> None:
        self.version_combo.setEnabled(enabled)
        self.page_button.setEnabled(enabled)

    def open_url(self, url: str) -> None:
        if not url:
            return
        self.statusBar().showMessage(f"打开下载: {url}")
        QDesktopServices.openUrl(QUrl(url))

    def open_program_page(self) -> None:
        if self.current_program and self.current_program.get("page_url"):
            QDesktopServices.openUrl(QUrl(str(self.current_program["page_url"])))

    def copy_json(self) -> None:
        text = self.raw_text.toPlainText()
        if not text:
            return
        QApplication.clipboard().setText(text)
        self.statusBar().showMessage("JSON 已复制到剪贴板")

    def save_json(self) -> None:
        payload = self.current_detail or {
            "programs": self.programs,
        }
        if not self.current_detail and not self.programs:
            QMessageBox.information(self, "没有数据", "请先加载程序列表。")
            return
        default_name = f"program-{self.current_slug}.json" if self.current_slug else "programs.json"
        filename, _ = QFileDialog.getSaveFileName(
            self,
            "保存 JSON",
            default_name,
            "JSON 文件 (*.json);;所有文件 (*)",
        )
        if not filename:
            return
        try:
            Path(filename).write_text(
                json.dumps(payload, ensure_ascii=False, indent=2) + "\n",
                encoding="utf-8",
            )
        except OSError as exc:
            QMessageBox.warning(self, "保存失败", str(exc))
            return
        self.statusBar().showMessage(f"已保存: {filename}")

    def closeEvent(self, event) -> None:  # noqa: N802
        for thread in self.threads:
            if thread.isRunning():
                thread.wait(1000)
        super().closeEvent(event)


def apply_light_palette(app: QApplication) -> None:
    """强制浅色调色板，避免系统深色模式让下拉框弹层变成黑底黑字。"""
    palette = app.palette()
    colors = {
        QPalette.ColorRole.Window: "#f6f8fa",
        QPalette.ColorRole.WindowText: "#1f2328",
        QPalette.ColorRole.Base: "#ffffff",
        QPalette.ColorRole.AlternateBase: "#f6f8fa",
        QPalette.ColorRole.ToolTipBase: "#ffffff",
        QPalette.ColorRole.ToolTipText: "#1f2328",
        QPalette.ColorRole.Text: "#1f2328",
        QPalette.ColorRole.Button: "#f6f8fa",
        QPalette.ColorRole.ButtonText: "#1f2328",
        QPalette.ColorRole.Highlight: "#0969da",
        QPalette.ColorRole.HighlightedText: "#ffffff",
    }
    for role, color in colors.items():
        palette.setColor(role, QColor(color))
    app.setPalette(palette)


def main() -> int:
    app = QApplication(sys.argv)
    app.setStyle("Fusion")
    app.setFont(QFont("Microsoft YaHei UI", 10))
    try:
        app.styleHints().setColorScheme(Qt.ColorScheme.Light)  # type: ignore[attr-defined]
    except Exception:
        pass
    apply_light_palette(app)
    app.setStyleSheet(STYLE_SHEET)
    window = MainWindow()
    window.show()
    return app.exec()


if __name__ == "__main__":
    raise SystemExit(main())
