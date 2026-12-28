<?php

namespace App\Http\Requests\Nexus;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Some pages show one edit form per record: a section page has a form for every topic and sub section,
 * a topic page one for each editable post. So that each form's errors appear next to the right form,
 * every form keeps its fields under a path named after its record (for example `topicUpdate12.title`)
 * and has its own error bag (`topicUpdate12`).
 *
 * The record is the one in the route, so the field path, the error bag and the record being
 * updated always agree.
 */
trait InlineEditForm
{
    /**
     * The route parameter that holds the record being edited, such as 'topic'.
     */
    abstract protected function routeParameter(): string;

    /**
     * Where this record's fields sit in the request, such as "topicUpdate12" or "form.section12".
     */
    abstract protected function fieldPath(int|string $id): string;

    /**
     * The name of this record's error bag, such as "topicUpdate12".
     */
    abstract protected function errorBagName(int|string $id): string;

    /**
     * The record being edited, from the route.
     */
    protected function editedRecord(): Model
    {
        $record = $this->route($this->routeParameter());

        if (! $record instanceof Model) {
            throw new NotFoundHttpException;
        }

        return $record;
    }

    /**
     * The full request key for one of this record's fields, for use in rules() and messages().
     */
    protected function field(string $name): string
    {
        return $this->fieldPath($this->editedRecord()->getKey()).'.'.$name;
    }

    /**
     * The validated fields of this record's form, without the path around them.
     *
     * @return array<string, mixed>
     */
    public function fields(): array
    {
        return Arr::get($this->validated(), $this->fieldPath($this->editedRecord()->getKey()), []);
    }

    /**
     * Name the error bag before validation runs, so failures go to this record's form.
     */
    protected function prepareForValidation(): void
    {
        $this->errorBag = $this->errorBagName($this->editedRecord()->getKey());
    }
}
