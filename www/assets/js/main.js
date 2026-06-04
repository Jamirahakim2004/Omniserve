/* ═══════════════════════════════════════════════════
   Jamila – Main JavaScript
═══════════════════════════════════════════════════ */

"use strict";

// ─── Utility ────────────────────────────────────────
const $ = (sel, ctx = document) => ctx.querySelector(sel);
const $$ = (sel, ctx = document) => [...ctx.querySelectorAll(sel)];

function on(el, event, fn, opts) {
  if (el) el.addEventListener(event, fn, opts);
}
function delegate(parent, event, selector, fn) {
  on(parent, event, (e) => {
    const t = e.target.closest(selector);
    if (t && parent.contains(t)) fn.call(t, e, t);
  });
}

// ─── DOM Ready ──────────────────────────────────────
document.addEventListener("DOMContentLoaded", () => {
  initNav();
  initSidebar();
  initDropdowns();
  initTabs();
  initStars();
  initModals();
  initPasswordToggle();
  initAlerts();
  initScrollHeader();
  initNotifications();
  initUploadArea();
  initCalendar();
  initChatInput();
  initRoleSelector();
});

// ─── Sticky header scroll effect ───────────────────
function initScrollHeader() {
  const header = $("#siteHeader");
  if (!header) return;
  const onScroll = () =>
    header.classList.toggle("scrolled", window.scrollY > 10);
  window.addEventListener("scroll", onScroll, { passive: true });
}

// ─── Mobile nav ──────────────────────────────────────
function initNav() {
  const btn = $("#mobileMenuBtn");
  const links = $("#navLinks");
  if (!btn || !links) return;
  on(btn, "click", () => links.classList.toggle("open"));
  document.addEventListener("click", (e) => {
    if (!e.target.closest("#navLinks") && !e.target.closest("#mobileMenuBtn")) {
      links.classList.remove("open");
    }
  });
}

// ─── Dashboard sidebar ───────────────────────────────
function initSidebar() {
  const toggle = $("#sidebarToggle");
  const sidebar = $("#sidebar");
  const closeBtn = $("#sidebarClose");
  if (!sidebar) return;

  // Create overlay
  let overlay = document.createElement("div");
  overlay.className = "sidebar-overlay";
  document.body.appendChild(overlay);

  const open = () => {
    sidebar.classList.add("open");
    overlay.classList.add("show");
  };
  const close = () => {
    sidebar.classList.remove("open");
    overlay.classList.remove("show");
  };

  on(toggle, "click", open);
  on(closeBtn, "click", close);
  on(overlay, "click", close);
}

// ─── Dropdowns (notifications, user menu) ─────────────
function initDropdowns() {
  const pairs = [
    { btn: "#notifBtn", panel: "#notifPanel", wrap: "#notifWrap" },
    { btn: "#userMenuBtn", panel: "#userMenu", wrap: "#userMenuWrap" },
  ];

  pairs.forEach(({ btn, panel, wrap }) => {
    const btnEl = $(btn);
    const panelEl = $(panel);
    if (!btnEl || !panelEl) return;

    on(btnEl, "click", (e) => {
      e.stopPropagation();
      const isVisible = panelEl.style.display !== "none";
      closeAllDropdowns();
      if (!isVisible) panelEl.style.display = "block";
    });
  });

  document.addEventListener("click", (e) => {
    const inAnyWrap = pairs.some(({ wrap }) => {
      const w = $(wrap);
      return w && w.contains(e.target);
    });
    if (!inAnyWrap) closeAllDropdowns();
  });
}

function closeAllDropdowns() {
  $$(".dropdown-panel").forEach((p) => (p.style.display = "none"));
}

// ─── Notifications fetch ─────────────────────────────
function initNotifications() {
  const notifList = $("#notifList");
  const notifBtn = $("#notifBtn");
  if (!notifList || !notifBtn) return;

  on(notifBtn, "click", async () => {
    if (notifList.dataset.loaded) return;
    try {
      const appUrl =
        document.querySelector('meta[name="app-url"]')?.content || "";
      const res = await fetch(appUrl + "/api/notifications.php?action=list");
      const data = await res.json();
      if (data.notifications && data.notifications.length > 0) {
        notifList.innerHTML = data.notifications
          .map(
            (n) => `
          <a class="notif-item ${n.is_read == 0 ? "unread" : ""}" href="${n.link || "#"}">
            ${n.is_read == 0 ? '<span class="notif-dot"></span>' : ""}
            <div>
              <div class="notif-title">${escHtml(n.title)}</div>
              <div class="notif-body">${escHtml(n.body || "")}</div>
              <div class="notif-time">${escHtml(n.created_at)}</div>
            </div>
          </a>
        `,
          )
          .join("");
      } else {
        notifList.innerHTML =
          '<div class="dropdown-empty">No notifications yet.</div>';
      }
      notifList.dataset.loaded = "1";
    } catch {
      notifList.innerHTML = '<div class="dropdown-empty">Failed to load.</div>';
    }
  });
}

// ─── Tabs ────────────────────────────────────────────
function initTabs() {
  $$(".tabs").forEach((tabsEl) => {
    const btns = $$(".tab-btn", tabsEl);
    const panels = $$(
      ".tab-panel",
      tabsEl.closest(".tabs-container") || document,
    );

    btns.forEach((btn) => {
      on(btn, "click", () => {
        btns.forEach((b) => b.classList.remove("active"));
        btn.classList.add("active");
        const target = btn.dataset.tab;
        panels.forEach((p) =>
          p.classList.toggle("active", p.dataset.tabContent === target),
        );
      });
    });

    // Activate first
    if (btns[0] && !btns.some((b) => b.classList.contains("active")))
      btns[0].click();
  });
}

// ─── Star ratings ────────────────────────────────────
function initStars() {
  $$(".stars-editable").forEach((wrap) => {
    const stars = $$(".star", wrap);
    const input = document.getElementById(wrap.dataset.inputId);

    stars.forEach((star, i) => {
      on(star, "mouseenter", () =>
        stars.forEach((s, j) => s.classList.toggle("hovered", j <= i)),
      );
      on(star, "mouseleave", () =>
        stars.forEach((s) => s.classList.remove("hovered")),
      );
      on(star, "click", () => {
        const val = star.dataset.value;
        stars.forEach((s, j) => s.classList.toggle("filled", j < val));
        if (input) input.value = val;
        wrap.dataset.rating = val;
      });
    });
  });

  // CSS-only rating inputs (for forms)
  $$(".rating-input").forEach((ri) => {
    const labels = $$("label", ri);
    labels.forEach((lbl) => {
      on(lbl, "click", () => {
        const val = lbl.getAttribute("for").replace(/\D/g, "");
        ri.closest(".form-group")
          ?.querySelector("input[type=hidden]")
          ?.setAttribute("value", val);
      });
    });
  });
}

// ─── Modals ──────────────────────────────────────────
function initModals() {
  delegate(document, "click", "[data-modal-open]", (e, el) => {
    const modal = document.getElementById(el.dataset.modalOpen);
    if (modal) modal.hidden = false;
  });
  delegate(document, "click", "[data-modal-close]", (e, el) => {
    el.closest(".modal-overlay").hidden = true;
  });
  $$(".modal-overlay").forEach((overlay) => {
    on(overlay, "click", (e) => {
      if (e.target === overlay) overlay.hidden = true;
    });
  });
  document.addEventListener("keydown", (e) => {
    if (e.key === "Escape")
      $$(".modal-overlay:not([hidden])").forEach((m) => (m.hidden = true));
  });
}

// ─── Password toggle ──────────────────────────────────
function initPasswordToggle() {
  $$(".password-toggle").forEach((btn) => {
    const inp =
      btn.previousElementSibling ||
      btn.closest(".input-group")?.querySelector("input");
    if (!inp) return;
    on(btn, "click", () => {
      const isText = inp.type === "text";
      inp.type = isText ? "password" : "text";
      btn.innerHTML = isText
        ? '<i class="fa fa-eye"></i>'
        : '<i class="fa fa-eye-slash"></i>';
    });
  });
}

// ─── Dismissible alerts ───────────────────────────────
function initAlerts() {
  $$(".alert-dismissible").forEach((alert) => {
    setTimeout(() => {
      alert.style.transition = "opacity .4s";
      alert.style.opacity = "0";
      setTimeout(() => alert.remove(), 400);
    }, 5000);
  });
}

// ─── Upload area drag & drop ──────────────────────────
function initUploadArea() {
  $$(".upload-area").forEach((area) => {
    const input =
      area.querySelector("input[type=file]") ||
      document.getElementById(area.dataset.inputId);
    if (input) {
      on(area, "click", () => input.click());
      on(input, "change", () => updateUploadPreview(area, input));
    }
    on(area, "dragover", (e) => {
      e.preventDefault();
      area.classList.add("dragover");
    });
    on(area, "dragleave", () => area.classList.remove("dragover"));
    on(area, "drop", (e) => {
      e.preventDefault();
      area.classList.remove("dragover");
      if (input && e.dataTransfer.files.length) {
        input.files = e.dataTransfer.files;
        updateUploadPreview(area, input);
      }
    });
  });
}
function updateUploadPreview(area, input) {
  const files = input.files;
  if (!files.length) return;
  const file = files[0];
  
  // Remove existing preview
  const existingPreview = area.querySelector(".upload-preview");
  if (existingPreview) existingPreview.remove();
  
  // Check if it's an image
  if (file.type.startsWith("image/")) {
    const reader = new FileReader();
    reader.onload = function(e) {
      const preview = document.createElement("img");
      preview.className = "upload-preview";
      preview.style.maxWidth = "100%";
      preview.style.maxHeight = "200px";
      preview.style.objectFit = "cover";
      preview.style.borderRadius = "8px";
      preview.style.marginTop = "12px";
      preview.src = e.target.result;
      area.appendChild(preview);
    };
    reader.readAsDataURL(file);
  } else {
    const names = Array.from(files).map((f) => f.name).join(", ");
    const preview = document.createElement("p");
    preview.className = "upload-preview text-primary mt-8";
    preview.style.fontSize = ".85rem";
    preview.textContent = `Selected: ${names}`;
    area.appendChild(preview);
  }
}

// ─── Mini calendar ────────────────────────────────────
function initCalendar() {
  const calWrap = $(".calendar-wrap");
  if (!calWrap) return;
  let year = new Date().getFullYear();
  let month = new Date().getMonth();

  const title = calWrap.querySelector(".cal-month-title");
  const grid = calWrap.querySelector(".calendar-grid");
  const prevBtn = calWrap.querySelector(".cal-prev");
  const nextBtn = calWrap.querySelector(".cal-next");
  const markedDates = JSON.parse(calWrap.dataset.marked || "{}");

  function render() {
    if (!grid) return;
    const firstDay = new Date(year, month, 1).getDay();
    const daysInMonth = new Date(year, month + 1, 0).getDate();
    const today = new Date();

    if (title)
      title.textContent = new Date(year, month).toLocaleDateString("en", {
        month: "long",
        year: "numeric",
      });

    // Keep day-name headers (first 7 cells)
    const headers = $$(".calendar-day-name", grid);
    const cells = $$(".calendar-cell", grid);
    cells.forEach((c) => c.remove());

    // Fill blanks
    for (let i = 0; i < firstDay; i++) {
      const cell = document.createElement("div");
      cell.className = "calendar-cell other-month";
      grid.appendChild(cell);
    }

    for (let d = 1; d <= daysInMonth; d++) {
      const cell = document.createElement("div");
      const dateStr = `${year}-${String(month + 1).padStart(2, "0")}-${String(d).padStart(2, "0")}`;
      let cls = "calendar-cell";
      if (
        d === today.getDate() &&
        month === today.getMonth() &&
        year === today.getFullYear()
      )
        cls += " today";
      if (markedDates[dateStr] === "booked") cls += " booked";
      else if (markedDates[dateStr] === "blocked") cls += " unavailable";
      else if (markedDates[dateStr] === "available") cls += " available";
      cell.className = cls;
      cell.textContent = d;
      cell.dataset.date = dateStr;
      cell.dataset.status = markedDates[dateStr] || "not_set";
      grid.appendChild(cell);
    }
  }

  on(prevBtn, "click", () => {
    if (--month < 0) {
      month = 11;
      year--;
    }
    render();
  });
  on(nextBtn, "click", () => {
    if (++month > 11) {
      month = 0;
      year++;
    }
    render();
  });
  render();
}

// ─── Chat auto-resize textarea ───────────────────────
function initChatInput() {
  const ta = $(".chat-input textarea");
  if (!ta) return;
  on(ta, "input", () => {
    ta.style.height = "44px";
    ta.style.height = Math.min(ta.scrollHeight, 120) + "px";
  });
  on(ta, "keydown", (e) => {
    if (e.key === "Enter" && !e.shiftKey) {
      e.preventDefault();
      ta.closest("form")?.requestSubmit();
    }
  });
  // Scroll chat to bottom
  const msgs = $(".chat-messages");
  if (msgs) msgs.scrollTop = msgs.scrollHeight;
}

// ─── Role selector (register page) ───────────────────
function initRoleSelector() {
  $$(".role-option").forEach((opt) => {
    on(opt, "click", () => {
      $$(".role-option").forEach((o) => o.classList.remove("selected"));
      opt.classList.add("selected");
      const roleInput = document.getElementById("role");
      if (roleInput) roleInput.value = opt.dataset.role;
    });
  });
}

// ─── AJAX Form Submit helper ──────────────────────────
function ajaxForm(form, onSuccess, onError) {
  on(form, "submit", async (e) => {
    e.preventDefault();
    const btn = form.querySelector("[type=submit]");
    if (btn) {
      btn.disabled = true;
      btn.textContent = "Please wait…";
    }
    try {
      const res = await fetch(form.action || "", {
        method: form.method || "POST",
        body: new FormData(form),
      });
      const data = await res.json();
      if (data.success) onSuccess(data);
      else onError(data.message || "An error occurred.");
    } catch {
      onError("Network error. Please try again.");
    } finally {
      if (btn) {
        btn.disabled = false;
      }
    }
  });
}

// ─── Flash message helper ─────────────────────────────
function showFlash(message, type = "success") {
  const div = document.createElement("div");
  div.className = `alert alert-${type} alert-dismissible`;
  div.innerHTML = `${escHtml(message)}<button class="alert-close" onclick="this.parentElement.remove()">×</button>`;
  const content = $(".dashboard-content") || $("main") || document.body;
  content.prepend(div);
  setTimeout(() => {
    div.style.opacity = "0";
    setTimeout(() => div.remove(), 400);
  }, 4000);
}

// ─── Confirm dialog ───────────────────────────────────
function confirmAction(message, callback) {
  if (window.confirm(message)) callback();
}

// ─── Escape HTML ──────────────────────────────────────
function escHtml(str) {
  const div = document.createElement("div");
  div.appendChild(document.createTextNode(str || ""));
  return div.innerHTML;
}

// ─── Search: dynamic filter ───────────────────────────
(function initSearchFilters() {
  const form = $("#searchForm");
  if (!form) return;
  $$("input, select", form).forEach((inp) => {
    on(inp, "change", () => {
      if (inp.type !== "text" && inp.type !== "number") form.submit();
    });
  });
})();

// ─── Booking request: price calculator ───────────────
(function initBookingCalc() {
  const durationEl = document.getElementById("event_duration");
  const priceEl = document.getElementById("calculated_price");
  const rateEl = document.getElementById("base_rate");
  if (!durationEl || !priceEl || !rateEl) return;

  durationEl.addEventListener("input", () => {
    const hours = parseFloat(durationEl.value) || 1;
    const rate = parseFloat(rateEl.dataset.rate) || 0;
    priceEl.textContent = "TZS " + (hours * rate).toLocaleString();
  });
})();

// ─── Availability status picker ───────────────────────
(function initAvailabilityToggle() {
  const picker = document.getElementById("availabilityPicker");
  const pickerDate = document.getElementById("availabilityPickerDate");
  let selectedCell = null;

  function setCellStatus(cell, status) {
    cell.dataset.status = status;
    cell.classList.toggle("available", status === "available");
    cell.classList.toggle("unavailable", status === "blocked");
    cell.classList.toggle("booked", status === "booked");
  }

  delegate(document, "click", ".calendar-cell[data-date]", (e, cell) => {
    const date = cell.dataset.date;
    if (!date || cell.classList.contains("other-month")) return;
    selectedCell = cell;
    if (pickerDate) pickerDate.textContent = date;
    if (picker) {
      picker.style.display = "block";
      picker.style.left = cell.offsetLeft + "px";
      picker.style.top = cell.offsetTop + cell.offsetHeight + 6 + "px";
    }
  });

  delegate(document, "click", "#availabilityPicker button[data-status]", async (e, btn) => {
    if (!selectedCell) return;
    const date = selectedCell.dataset.date;
    const next = btn.dataset.status;
    if (next === "booked") {
      showFlash("Booked status is set automatically when a client has a pending or confirmed booking.", "info");
      if (picker) picker.style.display = "none";
      return;
    }

    try {
      const fd = new FormData();
      fd.append("date", date);
      fd.append("status", next);
      fd.append(
        "csrf_token",
        document.getElementById("csrf_token")?.value || "",
      );
      const base =
        document.querySelector('meta[name="app-url"]')?.content || "";
      const res = await fetch(base + "/api/availability.php", {
        method: "POST",
        body: fd,
      });
      const data = await res.json();
      if (data.success) {
        setCellStatus(selectedCell, data.status);
        if (picker) picker.style.display = "none";
      } else {
        showFlash(data.message || "Could not update availability.", "danger");
      }
    } catch {
      showFlash("Network error. Please try again.", "danger");
    }
  });

  document.addEventListener("click", (e) => {
    if (!picker || picker.style.display === "none") return;
    if (e.target.closest("#availabilityPicker") || e.target.closest(".calendar-cell[data-date]")) return;
    picker.style.display = "none";
  });
})();

// ─── Message: real-time polling ───────────────────────
(function initMessagePolling() {
  const chatMessages = $(".chat-messages");
  if (!chatMessages) return;
  const bookingId = chatMessages.dataset.bookingId;
  const lastId = () => chatMessages.lastElementChild?.dataset.id || 0;
  if (!bookingId) return;

  setInterval(async () => {
    try {
      const appUrl =
        document.querySelector('meta[name="app-url"]')?.content || "";
      const res = await fetch(
        `${appUrl}/api/messages.php?action=poll&booking_id=${bookingId}&last_id=${lastId()}`,
      );
      const data = await res.json();
      if (data.messages && data.messages.length > 0) {
        data.messages.forEach((m) => {
          const div = document.createElement("div");
          div.className = `msg-bubble ${m.is_mine ? "sent" : "recv"}`;
          div.dataset.id = m.id;
          div.innerHTML = `<div class="msg-text">${escHtml(m.message)}</div><div class="msg-time">${escHtml(m.time)}</div>`;
          chatMessages.appendChild(div);
        });
        chatMessages.scrollTop = chatMessages.scrollHeight;
      }
    } catch {
      /* silent */
    }
  }, 5000);
})();
