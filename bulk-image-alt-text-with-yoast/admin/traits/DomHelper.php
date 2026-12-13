<?php
namespace Pagup\Bialty\Traits;

use \Pagup\Bialty\Core\Option;

trait DomHelper {

    /**
     * Sets the alt attribute for an image node if it's empty.
     *
     * Depending on the provided option, the alt attribute is set to
     * the focus keyword, the post title, the image name, or the focus
     * keyword and the post title, followed by the site title.
     * A rule that finds no text leaves the attribute as it is.
     *
     * @param string $option
     * @param \DOMElement $node
     * @param string $img_url
     */
    public function setEmpty($option, $node, $img_url)
    {
        if ( Option::check($option) )
        {
            $this->bialty_apply_rule( $node, Option::get($option), 'alt_empty_', $img_url );
        }

    }

    /**
     * Sets the alt attribute for an image node if it's not empty.
     *
     * Depending on the provided option, the alt attribute is set to
     * different combinations of focus keyword, post title, image name,
     * and site title. A rule that finds no text keeps the alt the author wrote.
     *
     * @param string $option The option to determine the alt text format.
     * @param \DOMElement $node The DOM element representing the image.
     * @param string $img_url The URL of the image, used for generating the image name.
     */
    public function setNotEmpty($option, $node, $img_url)
    {
        if ( Option::check($option) )
        {
            $this->bialty_apply_rule( $node, Option::get($option), 'alt_not_empty_', $img_url );
        }

    }

    /**
     * Sets alt attribute for images in Woocommerce if it's empty.
     *
     * @param string $option
     * @param \DOMElement $node
     * @param string $img_url
     */
    public function setEmptyWoo($option, $node, $img_url)
    {
        if ( Option::check($option) )
        {
            $this->bialty_apply_rule( $node, Option::get($option), 'woo_alt_empty_', $img_url );
        }

    }

    /**
     * Sets alt attribute for images in Woocommerce if it's not empty.
     *
     * @param string $option
     * @param \DOMElement $node
     * @param string $img_url
     */
    public function setNotEmptyWoo($option, $node, $img_url)
    {
        if ( Option::check($option) )
        {
            $this->bialty_apply_rule( $node, Option::get($option), 'woo_alt_not_empty_', $img_url );
        }

    }

    /**
     * Writes the alt that a saved rule computes, such as "alt_empty_title".
     *
     * A rule that finds no text (no focus keyword, no title, no file name) writes nothing:
     * the alt the author wrote, or its absence, is kept.
     *
     * @param \DOMElement $node    Image tag (getAttribute/setAttribute).
     * @param mixed       $rule    Saved rule.
     * @param string      $prefix  Prefix of the rules of the setting being applied, such as "alt_empty_".
     * @param string      $img_url Image URL.
     */
    private function bialty_apply_rule( $node, $rule, $prefix, $img_url )
    {
        if ( ! is_string( $rule ) || 0 !== strpos( $rule, $prefix ) ) {
            return;
        }

        $alt = $this->bialty_rule_text( substr( $rule, strlen( $prefix ) ), $img_url );

        if ( '' !== $alt ) {
            $node->setAttribute( 'alt', $alt );
        }
    }

    /**
     * Text of an alt rule, followed by the site title when that option is set.
     *
     * The focus keyword and the post title of the combined rule are joined only when both exist.
     *
     * @param string $mode    fkw, title, imagename or both.
     * @param string $img_url Image URL.
     * @return string The alt text, or an empty string when the rule finds no text.
     */
    private function bialty_rule_text( $mode, $img_url )
    {
        switch ( $mode ) {
            case 'fkw':
                $parts = array( $this->focus_keyword() );
                break;

            case 'title':
                $parts = array( $this->post_title() );
                break;

            case 'imagename':
                $parts = array( $this->image_name( $img_url ) );
                break;

            case 'both':
                $parts = array( $this->focus_keyword(), $this->post_title() );
                break;

            default:
                return '';
        }

        $text = array();
        foreach ( $parts as $part ) {
            $part = is_scalar( $part ) ? trim( (string) $part ) : '';
            if ( '' !== $part ) {
                $text[] = $part;
            }
        }

        return $text ? implode( ', ', $text ) . $this->site_title() : '';
    }

    /**
     * Text that a visitor reads in a string WordPress returns as HTML, such as a post title.
     *
     * Tags are removed and character references decoded once: the HTML API then encodes
     * the alt value once, when it writes the attribute.
     *
     * @param string $html HTML returned by WordPress.
     * @return string Plain text.
     */
    private function bialty_text( $html )
    {
        return html_entity_decode( wp_strip_all_tags( (string) $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
    }

    /**
     * Retrieves the focus keyword for the current post/page using Yoast SEO, Rank Math, SEOPress or All in One SEO.
     *
     * @return string The focus keyword for the current post/page.
     */
    public function focus_keyword()
    {
        global $wpdb;
        $post_id = get_queried_object_id();

        $focus_keyword = "";
        
        if ( class_exists('WPSEO_Meta') ) {

            // define focus keyword for Yoast SEO
            $focus_keyword = \WPSEO_Meta::get_value('focuskw', $post_id);

        }
        
        elseif ( class_exists('RankMath') ) {
    
            // define focus keyword for Rank Math
            $focus_keyword = get_post_meta( $post_id, 'rank_math_focus_keyword', true );

        }

        elseif ( defined('SEOPRESS_VERSION') || function_exists('seopress_get_service') ) {

            // define focus keyword for SEOPress
            $focus_keyword = get_post_meta( $post_id, '_seopress_analysis_target_kw', true );

        }

        elseif ( function_exists('aioseo') ) {

            // Define focus keyword for All in One SEO, read from its table when the table exists.
            // The rules ask for it once per image: it is read once per post and request. The group
            // is not persistent, so a change made in All in One SEO is read on the next request.
            wp_cache_add_non_persistent_groups( 'bialty' );
            $found  = false;
            $cached = wp_cache_get( 'aioseo_focus_keyword_' . $post_id, 'bialty', false, $found );

            if ( $found ) {
                return is_string( $cached ) ? $cached : '';
            }

            // Same two statements as before; the second is prepared where it runs.
            $aioseo_table = $wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}aioseo_posts'");

            if ( $aioseo_table === "{$wpdb->prefix}aioseo_posts" ) {

                $keyphrases = $wpdb->get_var( $wpdb->prepare( "SELECT keyphrases FROM {$wpdb->prefix}aioseo_posts WHERE post_id = %d", $post_id ) );

                if ($keyphrases) {

                    $keyphrases_data = json_decode($keyphrases, true);

                    if (isset($keyphrases_data['focus']['keyphrase'])) {
                        $focus_keyword = $keyphrases_data['focus']['keyphrase'];
                    }
                }
            }

            $focus_keyword = is_scalar( $focus_keyword ) ? (string) $focus_keyword : '';
            wp_cache_set( 'aioseo_focus_keyword_' . $post_id, $focus_keyword, 'bialty' );
        }

        return $focus_keyword;
    }

    /**
     * Retrieves the title of the current post, as the text a visitor reads.
     *
     * get_the_title() returns HTML: convert_chars() turns "&" into "&#038;" and
     * wptexturize() writes curly quotes as character references.
     *
     * @global WP_Post $post The global post object.
     * @return string The title of the current post.
     */
    public function post_title()
    {
        global $post;
        return $this->bialty_text( get_the_title( $post->ID ) );
    }

    /**
     * Readable name of the image file: "sonde-ambre-300x200.png?ver=1.2" gives "Sonde Ambre".
     *
     * The name comes from the path of the URL: its query string and its fragment are not part of the file name.
     *
     * @param string $url Image URL.
     * @return string The file name without extension or thumbnail size, or an empty string.
     */
    public function image_name($url)
    {
        // The query string and the fragment end the path; the scheme and the host start the URL.
        // Plain string functions: the plugin declares WordPress 4.1, older than wp_parse_url().
        $path = preg_replace( '/[?#].*$/s', '', (string) $url );
        $path = preg_replace( '#^(?:[a-z][a-z0-9+.\-]*:)?//[^/]*#i', '', $path );

        // A URL without a path, such as "https://example.test/?ver=1", names no file.
        if ( '' === trim( $path, '/' ) ) {
            return '';
        }

        // Remove the size part from the filename if it's a thumbnail
        $filename = preg_replace( '/-\d+x\d+$/', '', pathinfo( $path, PATHINFO_FILENAME ) );

        return $this->fileName($filename);
    }

    /**
     * Return the site title as a string, if the option is set. Otherwise an empty string.
     * The site title is prefixed with a comma and a space, so it can be appended to the alt text.
     *
     * @return string The site title, or an empty string if the option is not set.
     */
    public function site_title()
    {
        if ( ! Option::check('add_site_title') ) {
            return '';
        }

        // The site name is stored with esc_html() (sanitize_option()): its text is read like a title.
        $site_name = $this->bialty_text( get_bloginfo( 'name' ) );

        return '' === $site_name ? '' : ', ' . $site_name;
    }

    /**
     * Convert a string to title case, suitable for use as a file name.
     * This function cleans up dashes and underscores, converts to spaces, and then
     * capitalizes the first letter of each word.
     *
     * @param string $string The string to convert.
     * @return string The converted string.
     */
    public function fileName($string)
    {
        $string = preg_replace("/[\s-]+/", " ", $string); // clean dashes/whitespaces
        $string = preg_replace("/[_]/", " ", $string); // convert whitespaces/underscore to space
        $string = ucwords($string); // convert first letter of each word to capital
        return $string;
    }

    /**
     * Get the list of blacklist URL's string from Options, converts it to an array, and use the array map function to convert each URL to ID.
     * 
     * @return array
    */
    public function blacklist(): array
    {
        $blacklist = Option::check('blacklist') ? Option::get('blacklist') : [];

        if ( is_array($blacklist) ) {
            return $blacklist;
        }
        
        $urls_array = explode("\n", str_replace("\r", "", $blacklist));

        // Convert URL's to Id's, skipping URLs that don't return an ID
        $ids_array = array();
        foreach ($urls_array as $link) {
            $post_id = url_to_postid($link);
            if ($post_id > 0) {
                $ids_array[] = $post_id;
            }
        }

        return $ids_array;
    }
    
}
