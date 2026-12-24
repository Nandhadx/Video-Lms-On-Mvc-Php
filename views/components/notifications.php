<div class="dropdown" id="notif-dropdown">
  <button class="btn btn-outline-secondary position-relative notif-bell" type="button" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" id="notif-bell" aria-label="Notifications">
    <i data-lucide="bell" style="width:18px"></i>
    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill text-bg-danger d-none" id="notif-badge">0</span>
  </button>
  <div class="dropdown-menu dropdown-menu-end p-0 notif-panel">
    <div class="notif-head">
      <strong>Notifications</strong>
      <button type="button" class="btn btn-link btn-sm p-0" id="notif-mark-all">Mark all read</button>
    </div>
    <div id="notif-list" class="notif-list"><p class="notif-empty">Loading…</p></div>
    <div class="notif-push" id="notif-push" hidden>
      <p id="notif-push-text" role="status"></p>
      <button type="button" class="btn btn-sm btn-primary" id="notif-push-btn"></button>
    </div>
  </div>
</div>
