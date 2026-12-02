<?php

namespace Yllumi\Sayagi\libraries\FormBuilder\Components\image;

use Yllumi\Sayagi\libraries\FormBuilder\Components\BaseField;

class ImageField extends BaseField
{
    protected string $type      = 'image';
    protected array $attributes = [
        'class' => 'form-control',
    ];

    protected ?string $uploadUrl = null;

    public function setUploadUrl(string $url): static
    {
        $this->uploadUrl = $url;

        return $this;
    }

    public function render(): string
    {
        $id = str_replace(['[', ']'], ['__', ''], $this->name);

        $uploadHtml = '';
        if ($this->uploadUrl !== null && $this->uploadUrl !== '') {
            $url    = esc($this->uploadUrl);
            $name   = esc($this->name);
            $uploadHtml = <<<HTML
                    <div class="input-group input-group-sm mt-2">
                        <input type="file" class="form-control" accept="image/*"
                            onchange="FormBuilder.uploadImage(this, '{$url}', '{$name}')" />
                        <span class="input-group-text"><i class="bi bi-cloud-arrow-up"></i></span>
                    </div>
                HTML;
        }

        return <<<HTML
                <div class="form-group">
                    {$this->renderLabel()}
                    <input
                        type="text"
                        id="{$id}"
                        name="{$this->name}"
                        x-model="fields.{$this->name}"
                        placeholder="URL gambar atau path"
                        class="form-control" />
                    {$uploadHtml}
                    <template x-if="fields.{$this->name}">
                        <img :src="fields.{$this->name}" class="mt-2 img-thumbnail d-block" style="max-height:80px;max-width:200px" alt="preview">
                    </template>
                </div>
            HTML;
    }
}
