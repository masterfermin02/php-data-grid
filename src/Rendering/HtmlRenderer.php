<?php

declare(strict_types=1);

namespace Masterfermin02\DataGrid\Rendering;

use Masterfermin02\DataGrid\Column;
use Masterfermin02\DataGrid\ColumnType;

final class HtmlRenderer implements Renderer
{
    public function render(GridView $view): string
    {
        return sprintf(
            '<section class="dg" id="dg-%s" data-datagrid%s tabindex="-1">%s%s%s%s%s%s%s</section>',
            self::e($view->id),
            // Texts for the optional script.
            $view->canCreate || $view->hasActions || $view->selectable
                ? ' data-dg-cancel="'.self::e($view->labels->cancel).'" data-dg-failed="'.self::e($view->labels->failed).'"'
                : '',
            $this->messages($view),
            $this->toolbar($view),
            $this->filters($view),
            $this->form($view),
            $this->selection($view),
            $this->table($view),
            $this->pagination($view),
        );
    }

    private function messages(GridView $view): string
    {
        $html = '';

        if ($view->notice !== null) {
            $html .= '<p class="dg-message" role="status">'.self::e($view->notice).'</p>';
        }

        if ($view->error !== null) {
            $html .= '<p class="dg-message dg-message-error" role="alert">'.self::e($view->error).'</p>';
        }

        return $html;
    }

    private function toolbar(GridView $view): string
    {
        $html = '';

        $searchable = $view->criteria->searchColumns !== [];

        if ($searchable || self::filterable($view) !== []) {
            // The filters belong to this form too, so it exists even when there is nothing to search.
            $html .= sprintf(
                '<form class="dg-search" id="dg-%s-search" method="get" action="%s"%s>',
                self::e($view->id),
                self::e($view->path),
                $searchable ? ' role="search"' : ' hidden',
            ).self::hiddenFields($view->foreignQuery);

            if ($view->criteria->sort !== null) {
                $html .= self::hiddenFields([$view->id => [
                    'sort' => $view->criteria->sort,
                    'dir' => $view->criteria->descending ? 'desc' : 'asc',
                ]]);
            }

            $html .= ! $searchable ? '' : sprintf(
                '<input type="search" name="%1$s[q]" value="%2$s" aria-label="%3$s" placeholder="%3$s"><button type="submit">%3$s</button>',
                self::e($view->id),
                self::e($view->criteria->search),
                self::e($view->labels->search),
            );

            if ($view->criteria->search !== '') {
                $html .= $this->link(($view->url)(['q' => null, 'page' => null]), $view->labels->clear, 'dg-button dg-quiet');
            }

            $html .= '</form>';
        }

        $actions = '';

        foreach ($view->exports as $format) {
            $actions .= sprintf(
                '<a class="dg-button" href="%s" download>%s</a>',
                self::e(($view->url)(['export' => $format->value])),
                self::e(sprintf($view->labels->export, strtoupper($format->value))),
            );
        }

        if ($view->canCreate) {
            $actions .= $this->link(($view->url)(['new' => 1]), $view->labels->add, 'dg-button dg-primary');
        }

        if ($actions !== '') {
            $html .= '<div class="dg-actions">'.$actions.'</div>';
        }

        return $html === '' ? '' : '<div class="dg-toolbar">'.$html.'</div>';
    }

    private function filters(GridView $view): string
    {
        $columns = self::filterable($view);

        if ($columns === []) {
            return '';
        }

        $active = count($view->filters);
        $form = 'form="'.self::e("dg-{$view->id}-search").'"';
        $html = '<details class="dg-filters"'.($active > 0 ? ' open' : '').'><summary>'.self::e($view->labels->filters)
            .($active > 0 ? " ({$active})" : '').'</summary><div class="dg-filter-fields">';

        foreach ($columns as $column) {
            $html .= $this->filter($view, $column, $form);
        }

        $html .= "</div><div class=\"dg-filter-actions\"><button type=\"submit\" {$form}>".self::e($view->labels->applyFilters).'</button>';

        if ($active > 0) {
            $html .= $this->link(($view->url)(['filter' => null, 'page' => null]), $view->labels->clearFilters, 'dg-button dg-quiet');
        }

        return $html.'</div></details>';
    }

    private function filter(GridView $view, Column $column, string $form): string
    {
        $id = "dg-{$view->id}-filter-{$column->name}";
        $values = $view->filters[$column->name] ?? [];
        $attributes = static fn (string $part): string => sprintf(
            'id="%s" name="%s" %s',
            self::e("{$id}-{$part}"),
            self::e("{$view->id}[filter][{$column->name}][{$part}]"),
            $form,
        );

        if ($column->type->isRange()) {
            $html = '<fieldset class="dg-filter"><legend>'.self::e($column->label).'</legend><div>';

            foreach (['from' => $view->labels->from, 'to' => $view->labels->to] as $part => $label) {
                $html .= sprintf(
                    '<span><label for="%s">%s</label><input %s %s value="%s"></span>',
                    self::e("{$id}-{$part}"),
                    self::e($label),
                    $column->type === ColumnType::Number ? 'type="number" step="any"' : 'type="date"',
                    $attributes($part),
                    self::e($values[$part] ?? ''),
                );
            }

            return $html.'</div></fieldset>';
        }

        $value = $values['is'] ?? '';
        $options = match ($column->type) {
            ColumnType::Select => $column->options,
            ColumnType::Boolean => ['1' => $view->labels->yes, '0' => $view->labels->no],
            default => null,
        };

        return sprintf('<div class="dg-filter"><label for="%s">%s</label>', self::e("{$id}-is"), self::e($column->label))
            .($options === null
                ? "<input type=\"text\" {$attributes('is')} value=\"".self::e($value).'">'
                : "<select {$attributes('is')}>".self::selectOptions($options, $value, $view->labels->all).'</select>')
            .'</div>';
    }

    /**
     * @return list<Column>
     */
    private static function filterable(GridView $view): array
    {
        return array_values(array_filter($view->columns, static fn (Column $c): bool => $c->filterable));
    }

    /**
     * The form of the ticked rows. Each checkbox belongs to it through its "form" attribute.
     */
    private function selection(GridView $view): string
    {
        if (! $view->selectable) {
            return '';
        }

        $html = sprintf(
            '<form class="dg-selection" id="dg-%s-selection" method="post" action="%s">%s<span data-dg-count="%s" aria-live="polite" hidden></span>',
            self::e($view->id),
            self::e(($view->url)([])),
            self::actionFields($view, []),
            self::e($view->labels->selected),
        );
        $name = self::e("{$view->id}[action]");

        foreach ($view->exports as $format) {
            $html .= sprintf(
                '<button type="submit" class="dg-button dg-small" name="%s" value="export-%s">%s</button>',
                $name,
                self::e($format->value),
                self::e(sprintf($view->labels->exportSelected, strtoupper($format->value))),
            );
        }

        if ($view->hasDelete) {
            $html .= sprintf(
                '<button type="submit" class="dg-button dg-small dg-danger" name="%s" value="delete-selected" data-dg-confirm="%s">%s</button>',
                $name,
                self::e($view->labels->confirmDeleteSelected),
                self::e($view->labels->deleteSelected),
            );
        }

        return $html.'</form>';
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function checkbox(GridView $view, array $row): string
    {
        // With nothing to export, a row that cannot be deleted has no use for it.
        if ($view->exports === [] && ! ($view->canDelete)($row)) {
            return '';
        }

        $key = self::text($row[$view->keyName] ?? null);

        return sprintf(
            '<input type="checkbox" form="%s" name="%s" value="%s" aria-label="%s" autocomplete="off">',
            self::e("dg-{$view->id}-selection"),
            self::e("{$view->id}[keys][]"),
            self::e($key),
            self::e("{$view->labels->select} {$key}"),
        );
    }

    private function table(GridView $view): string
    {
        $visible = array_values(array_filter($view->columns, static fn (Column $c): bool => ! $c->hidden));
        $html = '<div class="dg-scroll"><table><thead><tr>';

        if ($view->selectable) {
            // The optional script puts a "select all" checkbox here.
            $html .= sprintf('<th scope="col" class="dg-select" data-dg-select-all="%s"><span>%s</span></th>', self::e($view->labels->selectAll), self::e($view->labels->select));
        }

        foreach ($visible as $column) {
            $html .= $this->heading($view, $column);
        }

        if ($view->hasActions) {
            $html .= '<th scope="col">'.self::e($view->labels->actions).'</th>';
        }

        $html .= '</tr></thead><tbody>';

        foreach ($view->rows as $row) {
            $html .= '<tr>'.($view->selectable ? '<td class="dg-select">'.$this->checkbox($view, $row).'</td>' : '');

            foreach ($visible as $column) {
                $html .= sprintf(
                    '<td%s>%s</td>',
                    $column->type === ColumnType::Number ? ' class="dg-number"' : '',
                    $this->cell($view, $column, $row),
                );
            }

            if ($view->hasActions) {
                $html .= '<td class="dg-row-actions">'.$this->rowActions($view, $row).'</td>';
            }

            $html .= '</tr>';
        }

        if ($view->rows === []) {
            $html .= sprintf(
                '<tr><td class="dg-empty" colspan="%d">%s</td></tr>',
                count($visible) + ($view->hasActions ? 1 : 0) + ($view->selectable ? 1 : 0),
                self::e($view->labels->empty),
            );
        }

        return $html.'</tbody></table></div>';
    }

    private function heading(GridView $view, Column $column): string
    {
        $class = $column->type === ColumnType::Number ? ' class="dg-number"' : '';

        if (! $column->sortable) {
            return "<th scope=\"col\"{$class}>".self::e($column->label).'</th>';
        }

        $active = $view->criteria->sort === $column->name;
        $descending = $view->criteria->descending;
        $url = ($view->url)([
            'sort' => $column->name,
            'dir' => $active && ! $descending ? 'desc' : 'asc',
            'page' => null,
        ]);
        $aria = $active ? sprintf(' aria-sort="%s"', $descending ? 'descending' : 'ascending') : '';
        $arrow = $active ? '<span aria-hidden="true"> '.($descending ? '↓' : '↑').'</span>' : '';

        return "<th scope=\"col\"{$class}{$aria}><a data-dg-link href=\"".self::e($url).'">'.self::e($column->label).$arrow.'</a></th>';
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function cell(GridView $view, Column $column, array $row): string
    {
        $value = $row[$column->name] ?? null;

        if ($column->formatter !== null) {
            $text = ($column->formatter)($value, $row);

            return $column->rawHtml ? $text : self::e($text);
        }

        if ($column->type === ColumnType::Boolean && $value !== null) {
            return self::e($value ? $view->labels->yes : $view->labels->no);
        }

        $text = self::text($value);

        return self::e($column->options[$text] ?? $text);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function rowActions(GridView $view, array $row): string
    {
        $key = self::text($row[$view->keyName] ?? null);
        $html = '';

        if (($view->canEdit)($row)) {
            $html .= $this->link(($view->url)(['edit' => $key]), $view->labels->edit, 'dg-button dg-small');
        }

        if (($view->canDelete)($row)) {
            $html .= sprintf(
                '<form method="post" action="%s" data-dg-confirm="%s">%s<button type="submit" class="dg-button dg-small dg-danger">%s</button></form>',
                self::e(($view->url)([])),
                self::e($view->labels->confirmDelete),
                self::actionFields($view, ['action' => 'delete', 'key' => $key]),
                self::e($view->labels->delete),
            );
        }

        return $html;
    }

    /**
     * What every form that changes data must send, with its CSRF token.
     *
     * @param  array<string, string>  $fields
     */
    private static function actionFields(GridView $view, array $fields): string
    {
        return self::hiddenFields([$view->id => [...$fields, 'token' => $view->csrfToken]])
            .($view->csrfField === null ? '' : self::hiddenFields([$view->csrfField => $view->csrfToken]));
    }

    private function form(GridView $view): string
    {
        $form = $view->form;

        if ($form === null) {
            return '';
        }

        $html = sprintf('<form class="dg-form" method="post" action="%s">', self::e(($view->url)([])));
        $html .= self::actionFields($view, $form->key === null
            ? ['action' => 'create']
            : ['action' => 'update', 'key' => $form->key]);

        foreach ($view->columns as $column) {
            if ($column->editable) {
                $html .= $this->field($view, $form, $column);
            }
        }

        return $html.sprintf(
            '<div class="dg-form-actions"><button type="submit" class="dg-primary">%s</button>%s</div></form>',
            self::e($view->labels->save),
            $this->link(($view->url)([]), $view->labels->cancel, 'dg-button dg-quiet'),
        );
    }

    private function field(GridView $view, FormState $form, Column $column): string
    {
        $id = self::e("dg-{$view->id}-{$column->name}");
        $name = self::e("{$view->id}[data][{$column->name}]");
        $value = self::text($form->values[$column->name] ?? null);
        $error = $form->errors[$column->name] ?? null;
        $attributes = "id=\"{$id}\" name=\"{$name}\""
            .($column->required && $column->type !== ColumnType::Boolean ? ' required' : '')
            .($error !== null ? " aria-invalid=\"true\" aria-describedby=\"{$id}-error\"" : '');

        $control = match ($column->type) {
            ColumnType::LongText => "<textarea rows=\"4\" {$attributes}>\n".self::e($value).'</textarea>',
            ColumnType::Select => "<select {$attributes}>".self::selectOptions($column->options, $value, $view->labels->choose).'</select>',
            // The hidden field submits 0 when the box is not ticked.
            ColumnType::Boolean => "<input type=\"hidden\" name=\"{$name}\" value=\"0\"><input type=\"checkbox\" value=\"1\" {$attributes}"
                .(in_array($value, ['', '0'], true) ? '' : ' checked').'>',
            ColumnType::DateTime => "<input type=\"datetime-local\" step=\"1\" {$attributes} value=\"".self::e(str_replace(' ', 'T', $value)).'">',
            ColumnType::Number => "<input type=\"number\" step=\"any\" {$attributes} value=\"".self::e($value).'">',
            default => "<input type=\"{$column->type->value}\" {$attributes} value=\"".self::e($value).'">',
        };

        return "<div class=\"dg-field\"><label for=\"{$id}\">".self::e($column->label)
            .($column->required ? ' <span aria-hidden="true">*</span>' : '')."</label>{$control}"
            .($error !== null ? "<p class=\"dg-field-error\" id=\"{$id}-error\">".self::e($error).'</p>' : '')
            .'</div>';
    }

    /**
     * @param  array<int|string, string>  $options
     */
    private static function selectOptions(array $options, string $current, string $empty): string
    {
        $html = '<option value="">'.self::e($empty).'</option>';

        foreach ($options as $value => $label) {
            $value = (string) $value;
            $html .= sprintf('<option value="%s"%s>%s</option>', self::e($value), $value === $current ? ' selected' : '', self::e($label));
        }

        return $html;
    }

    private function pagination(GridView $view): string
    {
        if ($view->total === 0) {
            return '';
        }

        $first = $view->criteria->offset + 1;
        $html = '<div class="dg-footer"><span>'
            .self::e(sprintf($view->labels->range, $first, $first + count($view->rows) - 1, $view->total)).'</span>';

        if ($view->pages > 1) {
            $html .= '<nav class="dg-pages" aria-label="'.self::e($view->id).'">';

            if ($view->page > 1) {
                $html .= $this->link(($view->url)(['page' => $view->page - 1]), $view->labels->previous);
            }

            $previous = 0;

            foreach (self::pageNumbers($view->page, $view->pages) as $number) {
                if ($number > $previous + 1) {
                    $html .= '<span aria-hidden="true">…</span>';
                }

                $html .= $number === $view->page
                    ? '<span class="dg-current" aria-current="page">'.$number.'</span>'
                    : $this->link(($view->url)(['page' => $number]), (string) $number);
                $previous = $number;
            }

            if ($view->page < $view->pages) {
                $html .= $this->link(($view->url)(['page' => $view->page + 1]), $view->labels->next);
            }

            $html .= '</nav>';
        }

        return $html.'</div>';
    }

    /**
     * @return list<int>
     */
    private static function pageNumbers(int $page, int $pages): array
    {
        $numbers = [1, $pages, ...range(max(1, $page - 2), min($pages, $page + 2))];
        sort($numbers);

        return array_values(array_unique($numbers));
    }

    private function link(string $url, string $text, string $class = ''): string
    {
        return '<a data-dg-link'.($class === '' ? '' : " class=\"{$class}\"").' href="'.self::e($url).'">'.self::e($text).'</a>';
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    private static function hiddenFields(array $values, string $prefix = ''): string
    {
        $html = '';

        foreach ($values as $key => $value) {
            $name = $prefix === '' ? (string) $key : "{$prefix}[{$key}]";
            $html .= is_array($value)
                ? self::hiddenFields($value, $name)
                : '<input type="hidden" name="'.self::e($name).'" value="'.self::e(self::text($value)).'">';
        }

        return $html;
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) || $value instanceof \Stringable ? (string) $value : '';
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
