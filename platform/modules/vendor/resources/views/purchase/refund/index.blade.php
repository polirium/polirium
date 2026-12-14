<x-ui.layouts::app>
    @livewire('modules/vendor::purchase.refund.view', ['refund_id' => $id])
    @livewire('modules/vendor::index.modal.modal-create-vendor')
    @livewire('modules/vendor::purchase.modal.modal-import-refund')
</x-ui.layouts::app>
