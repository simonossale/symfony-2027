<?php

#[Attribute]
class Label
{
    public function __construct(public string $text) {}
}
#[Label('Offre emploi')]
class LabeledJobOffer {}

$reflection = new ReflectionClass(LabeledJobOffer::class);
$attributes = $reflection->getAttributes(Label::class);
$label = $attributes[0]->newInstance();
echo $label->text, PHP_EOL;
?>
