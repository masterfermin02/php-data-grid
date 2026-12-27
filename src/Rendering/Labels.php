<?php

declare(strict_types=1);

namespace Masterfermin02\DataGrid\Rendering;

/**
 * Interface texts. Use a preset, or pass your own named arguments.
 */
final readonly class Labels
{
    public function __construct(
        public string $search = 'Search',
        public string $clear = 'Clear',
        public string $add = 'Add',
        public string $edit = 'Edit',
        public string $delete = 'Delete',
        public string $save = 'Save',
        public string $cancel = 'Cancel',
        public string $actions = 'Actions',
        public string $empty = 'No records found.',
        public string $previous = 'Previous',
        public string $next = 'Next',
        public string $range = '%d–%d of %d',
        public string $export = 'Export %s',
        public string $yes = 'Yes',
        public string $no = 'No',
        public string $choose = 'Choose…',
        public string $confirmDelete = 'Delete this record? This cannot be undone.',
        public string $saved = 'Changes saved.',
        public string $deleted = 'Record deleted.',
        public string $required = 'This field is required.',
        public string $invalid = 'This value is not valid.',
        public string $expired = 'The form expired. Please try again.',
        public string $notAllowed = 'You cannot do that with this record.',
        public string $fixErrors = 'Please check the highlighted fields.',
        public string $failed = 'We could not confirm the change. Reload the page to check before trying again.',
        public string $filters = 'Filters',
        public string $applyFilters = 'Apply filters',
        public string $clearFilters = 'Clear filters',
        public string $all = 'All',
        public string $from = 'From',
        public string $to = 'To',
        public string $select = 'Select',
        public string $selectAll = 'Select all the rows on this page',
        public string $selected = 'Selected: %d',
        public string $deleteSelected = 'Delete selected',
        public string $exportSelected = 'Export selected to %s',
        public string $confirmDeleteSelected = 'Delete the selected records (%d)? This cannot be undone.',
        public string $noSelection = 'Select at least one record.',
        public string $deletedMany = 'Records deleted: %d.',
        public string $notDeleted = 'Could not be deleted: %d.',
    ) {}

    public static function english(): self
    {
        return new self;
    }

    public static function spanish(): self
    {
        return new self(
            search: 'Buscar',
            clear: 'Limpiar',
            add: 'Agregar',
            edit: 'Editar',
            delete: 'Eliminar',
            save: 'Guardar',
            cancel: 'Cancelar',
            actions: 'Acciones',
            empty: 'No se encontraron registros.',
            previous: 'Anterior',
            next: 'Siguiente',
            range: '%d–%d de %d',
            export: 'Exportar %s',
            yes: 'Sí',
            no: 'No',
            choose: 'Elige…',
            confirmDelete: '¿Eliminar este registro? No se puede deshacer.',
            saved: 'Cambios guardados.',
            deleted: 'Registro eliminado.',
            required: 'Este campo es obligatorio.',
            invalid: 'Este valor no es válido.',
            expired: 'El formulario expiró. Inténtalo de nuevo.',
            notAllowed: 'No puedes hacer eso con este registro.',
            fixErrors: 'Revisa los campos marcados.',
            failed: 'No pudimos confirmar el cambio. Recarga la página para comprobarlo antes de intentarlo de nuevo.',
            filters: 'Filtros',
            applyFilters: 'Aplicar filtros',
            clearFilters: 'Quitar filtros',
            all: 'Todos',
            from: 'Desde',
            to: 'Hasta',
            select: 'Seleccionar',
            selectAll: 'Seleccionar todas las filas de esta página',
            selected: 'Seleccionados: %d',
            deleteSelected: 'Eliminar seleccionados',
            exportSelected: 'Exportar seleccionados a %s',
            confirmDeleteSelected: '¿Eliminar los registros seleccionados (%d)? No se puede deshacer.',
            noSelection: 'Selecciona al menos un registro.',
            deletedMany: 'Registros eliminados: %d.',
            notDeleted: 'No se pudieron eliminar: %d.',
        );
    }
}
