<footer class="footer-custom">
  <div class="footer-left">
    <span class="footer-logo">
      <i class="bi bi-shield-fill-check"></i> {{ config('oyster.brand.name') }}
    </span>
    <span class="footer-separator">|</span>
    <span class="footer-copy">&copy; {{ now()->year }} {{ config('oyster.brand.name') }} Admin · UI based on
      <a href="https://sparkadminpro.gumroad.com/" target="_blank" rel="noopener">Spark Admin</a> by
      <a href="https://www.themewagon.com/" target="_blank" rel="noopener">ThemeWagon</a></span>
  </div>
  <div class="footer-right">
    <ul class="footer-links">
      <li><a href="{{ route('admin.dashboard') }}" class="footer-link">Overview</a></li>
      <li><a href="{{ route('admin.audit-log.index') }}" class="footer-link">Audit log</a></li>
      <li><a href="{{ config('oyster.brand.frontend_url') }}" target="_blank" rel="noopener" class="footer-link">Web app</a></li>
      <li><a href="{{ route('admin.integrations.index') }}" class="footer-link">Status <span class="status-dot"></span></a></li>
    </ul>
  </div>
</footer>
