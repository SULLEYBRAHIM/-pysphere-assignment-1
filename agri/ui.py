"""Sidebar open/close controls and page styling.

Streamlit draws its own collapse button in the sidebar header. These
helpers add three more ways to work the sidebar:

* a "Close sidebar" button at the top of the sidebar,
* a floating "Menu" button on the page that reopens a closed sidebar,
* the Esc key, which closes an open sidebar.

The buttons run inside small same-origin iframes (streamlit components) and
click Streamlit's own collapse/expand controls, so Streamlit keeps track of
the sidebar state as usual.
"""

from __future__ import annotations

import streamlit as st
import streamlit.components.v1 as components

GREEN = "#2e7d32"

_SHARED_JS = """
const doc = window.parent.document;
function sidebarEl() { return doc.querySelector('[data-testid="stSidebar"]'); }
function sidebarOpen() {
  const s = sidebarEl();
  if (!s) return false;
  const a = s.getAttribute('aria-expanded');
  if (a !== null) return a === 'true';
  return s.getBoundingClientRect().width > 50;
}
function clickIn(sel) {
  const el = doc.querySelector(sel);
  if (!el) return false;
  (el.querySelector('button') || el).click();
  return true;
}
function closeSidebar() { if (sidebarOpen()) clickIn('[data-testid="stSidebarCollapseButton"]'); }
function openSidebar() { if (!sidebarOpen()) clickIn('[data-testid="stExpandSidebarButton"]'); }
"""


def sidebar_close_button() -> None:
    """A full-width 'Close sidebar' button. Call inside `with st.sidebar:`."""
    components.html(
        f"""
<style>
  body {{ margin: 0; font-family: "Source Sans Pro", sans-serif; }}
  button {{
    width: 100%; height: 38px; border-radius: 8px; cursor: pointer;
    border: 1px solid {GREEN}; background: #fff; color: {GREEN};
    font-size: 15px; font-weight: 600; display: flex; gap: 8px;
    align-items: center; justify-content: center;
  }}
  button:hover {{ background: {GREEN}; color: #fff; }}
  kbd {{ font-size: 11px; border: 1px solid currentColor; border-radius: 4px;
        padding: 0 4px; opacity: .7; font-family: inherit; }}
</style>
<button id="close" title="Hide the sidebar (Esc)">&#10005;&nbsp; Close sidebar <kbd>Esc</kbd></button>
<script>
{_SHARED_JS}
document.getElementById('close').addEventListener('click', closeSidebar);
</script>
""",
        height=42,
    )


def floating_menu_button() -> None:
    """Adds a 'Menu' button to the page that shows while the sidebar is closed.

    Also binds Esc to close the sidebar. Safe to call on every rerun: the
    button and key handler are created once per browser tab.
    """
    components.html(
        f"""
<script>
{_SHARED_JS}
if (!doc.getElementById('agri-menu-btn')) {{
  const style = doc.createElement('style');
  style.textContent = `
    #agri-menu-btn {{
      position: fixed; top: 64px; left: 14px; z-index: 999990;
      display: none; align-items: center; gap: 8px;
      padding: 8px 14px; border-radius: 999px; cursor: pointer;
      background: {GREEN}; color: #fff; border: none;
      font: 600 14px "Source Sans Pro", sans-serif;
      box-shadow: 0 2px 10px rgba(0,0,0,.18);
    }}
    #agri-menu-btn:hover {{ filter: brightness(1.1); }}
    #agri-menu-btn svg {{ width: 18px; height: 18px; }}
  `;
  doc.head.appendChild(style);

  const btn = doc.createElement('button');
  btn.id = 'agri-menu-btn';
  btn.title = 'Open the sidebar';
  btn.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M4 6h16M4 12h16M4 18h16"/></svg>Menu';
  btn.addEventListener('click', () => {{
    const s = doc.querySelector('[data-testid="stSidebar"]');
    const a = s && s.getAttribute('aria-expanded');
    const open = a !== null ? a === 'true' : (s && s.getBoundingClientRect().width > 50);
    if (!open) {{
      const el = doc.querySelector('[data-testid="stExpandSidebarButton"]');
      if (el) (el.querySelector('button') || el).click();
    }}
  }});
  doc.body.appendChild(btn);

  doc.addEventListener('keydown', (e) => {{
    if (e.key !== 'Escape') return;
    const tag = (e.target && e.target.tagName) || '';
    if (tag === 'INPUT' || tag === 'TEXTAREA') return;
    // Leave Esc alone while a dropdown or dialog is open.
    if (doc.querySelector('[data-baseweb="popover"], [role="dialog"]')) return;
    const s = doc.querySelector('[data-testid="stSidebar"]');
    const a = s && s.getAttribute('aria-expanded');
    const open = a !== null ? a === 'true' : (s && s.getBoundingClientRect().width > 50);
    if (open) {{
      const el = doc.querySelector('[data-testid="stSidebarCollapseButton"]');
      if (el) (el.querySelector('button') || el).click();
    }}
  }});

  const sync = () => {{
    const s = doc.querySelector('[data-testid="stSidebar"]');
    const a = s && s.getAttribute('aria-expanded');
    const open = a !== null ? a === 'true' : (s && s.getBoundingClientRect().width > 50);
    btn.style.display = open ? 'none' : 'inline-flex';
  }};
  setInterval(sync, 250);
  sync();
}}
</script>
""",
        height=0,
    )


def inject_css() -> None:
    st.markdown(
        f"""
<style>
  /* Keep Streamlit's own collapse arrow visible, not hover-only */
  [data-testid="stSidebarCollapseButton"] {{ display: inline-flex !important; visibility: visible !important; }}
  /* Hide the empty iframe that carries the floating-button script */
  iframe[height="0"] {{ display: none; }}
  [data-testid="stSidebar"] [data-testid="stExpander"] details {{
    border-radius: 10px; border-color: #d7e3d4; background: #fff;
  }}
  [data-testid="stSidebar"] [data-testid="stExpander"] summary p {{ font-weight: 600; }}
  [data-testid="stMetric"] {{
    background: #fff; border: 1px solid #e3ebe1; border-radius: 12px; padding: 12px 16px;
  }}
  .status-pill {{ display:inline-block; padding:2px 10px; border-radius:999px; font-weight:600; font-size:.85rem; color:#fff; }}
  .advice {{ border-left: 4px solid {GREEN}; background:#f3f8f2; padding:10px 14px; border-radius:6px; margin-bottom:8px; }}
  .brand {{ display:flex; align-items:center; gap:10px; margin: 0 0 4px 0; }}
  .brand b {{ font-size: 1.35rem; color: {GREEN}; }}
  .brand span {{ font-size: .8rem; color: #5f6f5c; }}
</style>
""",
        unsafe_allow_html=True,
    )


STATUS_COLORS = {"Low": "#c0392b", "Medium": "#d68910", "High": GREEN,
                 "Very low": "#7b241c"}


def pill(text: str) -> str:
    color = STATUS_COLORS.get(text, "#566573")
    return f'<span class="status-pill" style="background:{color}">{text}</span>'
