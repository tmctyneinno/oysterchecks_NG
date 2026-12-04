{{-- Shared confirmation dialog. Any form with data-confirm="message" uses it. --}}
<div class="modal fade" id="confirmModal" tabindex="-1" aria-labelledby="confirmModalTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content modal-content-custom">
      <div class="modal-body text-center p-4">
        <div class="confirm-icon mb-3"><i class="bi bi-exclamation-circle"></i></div>
        <h5 class="mb-2" id="confirmModalTitle">Are you sure?</h5>
        <p class="text-muted-green mb-4" id="confirmModalMessage"></p>
        <div class="d-flex justify-content-center gap-2">
          <button type="button" class="btn-custom btn-custom-light" data-bs-dismiss="modal">Cancel</button>
          <button type="button" class="btn-custom btn-custom-danger" id="confirmModalButton">Confirm</button>
        </div>
      </div>
    </div>
  </div>
</div>
