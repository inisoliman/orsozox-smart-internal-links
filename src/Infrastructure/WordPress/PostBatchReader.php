<?php

namespace Orsozox\SmartLinks\Infrastructure\WordPress;

use WP_Query;

class PostBatchReader
{
    /**
     * @param array<int, int> $categoryIds
     * @param array<int, string> $postTypes
     */
    public function read(int $page = 1, int $perPage = 10, array $categoryIds = [], array $postTypes = []): array
    {
        $postTypes = $this->postTypes($postTypes);

        if ($categoryIds !== [] && ! in_array('post', $postTypes, true)) {
            return [];
        }

        $args = [
            'post_type' => $categoryIds === [] ? $postTypes : array_values(array_intersect($postTypes, ['post'])),
            'post_status' => 'publish',
            'posts_per_page' => max(1, min(50, $perPage)),
            'paged' => max(1, $page),
            'fields' => 'all',
            'no_found_rows' => true,
        ];

        if ($categoryIds !== []) {
            $args['category__in'] = $categoryIds;
        }

        $query = new WP_Query($args);

        $items = [];

        foreach ($query->posts as $post) {
            $items[] = [
                'external_id' => (string) $post->ID,
                'content_type' => $post->post_type,
                'title' => get_the_title($post),
                'url' => get_permalink($post),
                'raw_html' => $this->contentHtml($post),
                'category_path' => $this->categoryPath((int) $post->ID),
                'language' => 'ar',
                'content_updated_at' => get_post_modified_time(DATE_ATOM, true, $post),
            ];
        }

        wp_reset_postdata();

        return $items;
    }

    /**
     * @param array<int, int> $categoryIds
     * @param array<int, string> $postTypes
     */
    public function count(array $categoryIds = [], array $postTypes = []): int
    {
        $postTypes = $this->postTypes($postTypes);

        if ($categoryIds !== [] && ! in_array('post', $postTypes, true)) {
            return 0;
        }

        $args = [
            'post_type' => $categoryIds === [] ? $postTypes : array_values(array_intersect($postTypes, ['post'])),
            'post_status' => 'publish',
            'posts_per_page' => 1,
            'paged' => 1,
            'fields' => 'ids',
            'no_found_rows' => false,
        ];

        if ($categoryIds !== []) {
            $args['category__in'] = $categoryIds;
        }

        $query = new WP_Query($args);

        return (int) $query->found_posts;
    }

    /**
     * @return array<int, string>
     */
    private function postTypes(array $postTypes): array
    {
        $allowed = self::availablePostTypeNames();
        $types = array_values(array_intersect($allowed, array_map('sanitize_key', $postTypes)));

        return $types === [] ? ['post'] : $types;
    }

    /**
     * @return array<int, string>
     */
    public static function availablePostTypeNames(): array
    {
        $types = get_post_types(['public' => true], 'names');

        if (! is_array($types)) {
            return ['post', 'page'];
        }

        unset($types['attachment']);

        return array_values(array_unique(array_merge(['post', 'page'], array_map('sanitize_key', $types))));
    }

    /**
     * @return array<string, string>
     */
    public static function availablePostTypes(): array
    {
        $objects = get_post_types(['public' => true], 'objects');
        $types = [];

        if (is_array($objects)) {
            foreach ($objects as $name => $object) {
                $key = sanitize_key((string) $name);

                if ($key === 'attachment') {
                    continue;
                }

                $types[$key] = (string) ($object->labels->name ?? $object->label ?? $key);
            }
        }

        $types = array_merge([
            'post' => 'المقالات',
            'page' => 'الصفحات',
        ], $types);

        return $types;
    }

    private function categoryPath(int $postId): ?string
    {
        $postType = (string) get_post_type($postId);
        $taxonomies = get_object_taxonomies($postType, 'objects');
        $parts = [];

        if (! is_array($taxonomies) || $taxonomies === []) {
            return null;
        }

        foreach ($taxonomies as $taxonomy) {
            if (empty($taxonomy->public) || empty($taxonomy->name)) {
                continue;
            }

            $terms = wp_get_post_terms($postId, (string) $taxonomy->name, ['fields' => 'names']);

            if (is_wp_error($terms) || ! is_array($terms) || $terms === []) {
                continue;
            }

            $label = (string) ($taxonomy->labels->singular_name ?? $taxonomy->label ?? $taxonomy->name);

            foreach ($terms as $term) {
                $parts[] = $label . ': ' . (string) $term;
            }
        }

        return $parts === [] ? null : implode(' > ', array_values(array_unique($parts)));
    }

    private function contentHtml(\WP_Post $post): string
    {
        setup_postdata($post);

        $rendered = apply_filters('the_content', (string) $post->post_content);

        return trim((string) $rendered) !== '' ? (string) $rendered : (string) $post->post_content;
    }
}
