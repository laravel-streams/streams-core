<?php namespace Anomaly\Streams\Platform\Entry\Parser;

use Anomaly\Streams\Platform\Assignment\Contract\AssignmentInterface;
use Anomaly\Streams\Platform\Field\Contract\FieldInterface;
use Anomaly\Streams\Platform\Model\EloquentModel;
use Anomaly\Streams\Platform\Stream\Contract\StreamInterface;

/**
 * Class EntryStreamParser
 *
 * @link    http://pyrocms.com/
 * @author  PyroCMS, Inc. <support@pyrocms.com>
 * @author  Ryan Thompson <ryan@pyrocms.com>
 */
class EntryStreamParser
{

    /**
     * Parse the stream data.
     *
     * @param  StreamInterface $stream
     * @return string
     */
    public function parse(StreamInterface $stream)
    {
        $string = '[';

        $this->parseStream($stream, $string);
        $this->parseAssignments($stream, $string);
        $this->parseTranslations($stream, $string);

        $string .= "\n]";

        return $string;
    }

    /**
     * Export a value as a safe PHP string literal.
     *
     * @param  mixed $value
     * @return string
     */
    protected function exportString($value)
    {
        return var_export((string) $value, true);
    }

    /**
     * Export an attribute value as a safe PHP scalar literal.
     *
     * @param  mixed $value
     * @return string
     */
    protected function exportValue($value)
    {
        if (is_array($value)) {
            $value = serialize($value);
        }

        if (is_object($value)) {
            $value = (string) $value;
        }

        if (is_int($value) || (is_float($value) && is_finite($value))) {
            return var_export($value, true);
        }

        if (is_string($value) && preg_match('/^-?(?:0|[1-9]\d*)(?:\.\d+)?$/', $value)) {
            return $value;
        }

        return var_export((string) $value, true);
    }

    /**
     * Parse the stream.
     *
     * @param StreamInterface $stream
     * @param                 $string
     */
    protected function parseStream(StreamInterface $stream, &$string)
    {
        foreach ($stream->getAttributes() as $key => $value) {
            $exportedKey   = $this->exportString($key);
            $exportedValue = $this->exportString($value);

            $string .= "\n{$exportedKey} => {$exportedValue},";
        }
    }

    /**
     * Parse the assignments.
     *
     * @param StreamInterface $stream
     * @param                 $string
     */
    protected function parseAssignments(StreamInterface $stream, &$string)
    {
        $string .= "\n'assignments' => [";

        foreach ($stream->getAssignments() as $assignment) {
            $this->parseAssignment($assignment, $string);
        }

        $string .= "\n],";
    }

    /**
     * Parse an assignment.
     *
     * @param AssignmentInterface $assignment
     * @param                     $string
     */
    protected function parseAssignment(AssignmentInterface $assignment, &$string)
    {
        $string .= "\n[";

        foreach ($assignment->getAttributes() as $key => $value) {
            $value         = $assignment->getAttribute($key);
            $exportedKey   = $this->exportString($key);
            $exportedValue = $this->exportValue($value);

            $string .= "\n{$exportedKey} => {$exportedValue},";
        }

        // Parse this assignment field.
        $this->parseField($assignment->getField(), $string);

        // Parse assignment translations.
        $this->parseTranslations($assignment, $string);

        $string .= "\n],";
    }

    /**
     * Parse an assignment field.
     *
     * @param FieldInterface $field
     * @param                $string
     */
    protected function parseField(FieldInterface $field, &$string)
    {
        $string .= "\n'field' => [";

        foreach ($field->getAttributes() as $key => $value) {
            $value = $field->getAttribute($key);

            if (is_array($value)) {
                $value = serialize($value);
            }

            $exportedKey   = $this->exportString($key);
            $exportedValue = $this->exportString($value);

            $string .= "\n{$exportedKey} => {$exportedValue},";
        }

        // Parse field translations.
        $this->parseTranslations($field, $string);

        $string .= "\n],";
    }

    /**
     * Parse a model's translations.
     *
     * @param EloquentModel $model
     * @param               $string
     */
    protected function parseTranslations(EloquentModel $model, &$string)
    {
        $string .= "\n'translations' => [";

        foreach ($model->getTranslations() as $translation) {
            $this->parseTranslation($translation, $string);
        }

        $string .= "\n],";
    }

    /**
     * Parse a translation.
     *
     * @param EloquentModel $translation
     * @param               $string
     */
    protected function parseTranslation(EloquentModel $translation, &$string)
    {
        $string .= "\n[";

        foreach ($translation->getAttributes() as $key => $value) {
            $value         = $translation->getAttribute($key);
            $exportedKey   = $this->exportString($key);
            $exportedValue = $this->exportValue($value);

            $string .= "\n{$exportedKey} => {$exportedValue},";
        }

        $string .= "\n],";
    }
}
