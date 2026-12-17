<?php

namespace App\DTOs;

readonly class ProjectDTO
{
    public function __construct(
        public string $title_id,
        public string $title_en,
        public ?string $slug = null,
        public ?string $excerpt_id = null,
        public ?string $excerpt_en = null,
        public ?string $problem_id = null,
        public ?string $problem_en = null,
        public ?string $solution_id = null,
        public ?string $solution_en = null,
        public ?string $content_id = null,
        public ?string $content_en = null,
        public ?string $thumbnail = null,
        public ?array $images = null,
        public ?array $tech_stack = null,
        public ?string $demo_url = null,
        public ?string $repo_url = null,
        public bool $is_featured = false,
        public string $status = 'draft',
        public ?string $published_at = null,
        public bool $show_in_cv = true,
        public ?string $meta_title_id = null,
        public ?string $meta_title_en = null,
        public ?string $meta_description_id = null,
        public ?string $meta_description_en = null,
    ) {}

    public static function fromRequest(array $validated): self
    {
        $reflection = new \ReflectionClass(self::class);
        $parameters = array_map(fn ($p) => $p->getName(), $reflection->getConstructor()->getParameters());

        $filtered = array_intersect_key($validated, array_flip($parameters));

        return new self(...$filtered);
    }

    public function toArray(): array
    {
        $data = get_object_vars($this);
        unset(
            $data['meta_title_id'],
            $data['meta_title_en'],
            $data['meta_description_id'],
            $data['meta_description_en'],
        );

        return array_filter($data, fn ($v) => $v !== null);
    }

    /**
     * @return array<string, ?string>
     */
    public function seoMetaArray(): array
    {
        return [
            'meta_title_id' => $this->meta_title_id ?: null,
            'meta_title_en' => $this->meta_title_en ?: null,
            'meta_description_id' => $this->meta_description_id ?: null,
            'meta_description_en' => $this->meta_description_en ?: null,
        ];
    }
}
