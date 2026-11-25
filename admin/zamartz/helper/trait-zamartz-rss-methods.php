<?php

defined( 'ABSPATH' ) || exit;

/**
 * Common functionality utilized in multiple class files. 
 * 
 * Trait class added to reduce code redundancy. Methods defined here are utilized in various classes for
 * building the RSS feeds for dashboard instance based on defined parameters.
 * 
 * @since      1.0.0
 * @author     Zachary Martz <zam@zamartz.com>
 */
trait Zamartz_RSS_Methods
{

    /**
     * Incorporate the trait functionalities for HTML template in this class
     * 
     * @see     zamartz/helper/trait-zamartz-html-template.php
     */
    use Zamartz_HTML_Template;

    /**
     * Links of the feed items already listed on this page, so an item that is
     * in more than one feed is only shown once.
     *
     * @since    2.3.0
     * @var      array
     */
    private $listed_feed_item_links = array();

    /**
     * The most items listed under each section: its newest ones.
     *
     * @since    2.3.0
     * @var      int
     */
    private $feed_items_per_section = 3;

    /**
     * The words on the link under each section that opens its full list on the site.
     *
     * @since    2.3.0
     * @var      array  Section title => link text.
     */
    private $feed_section_link_labels = array();

    /**
     * Build the row under a section that links to the section's full, live list on the site.
     *
     * The full list is the page the feed belongs to: for the feed at
     * /category/partner/feed that is /category/partner/.
     *
     * @since    2.3.0
     * @param    string  $feed_title  The section's title.
     * @param    string  $feed_url    The address of the section's feed.
     * @return   array   A row for the accordion table.
     */
    private function get_feed_section_link_row($feed_title, $feed_url)
    {
        $list_url = trailingslashit(preg_replace('#/feed/?$#', '', (string) $feed_url));
        $list_url .= '?utm_campaign=wp-' . strtolower(str_replace(' ', '-', $feed_title))
            . '&utm_source=' . rawurlencode(get_zamartz_feed_campaign_source())
            . '&utm_term=all';

        /* translators: %s: the title of a section, such as "Partners". */
        $link_text = isset($this->feed_section_link_labels[$feed_title]) ? $this->feed_section_link_labels[$feed_title] : sprintf(__('All %s', 'checkout-field-visibility-for-woocommerce'), $feed_title);

        return array(
            'data' => array(
                '<a target="_blank" href="' . esc_url($list_url) . '">' . esc_html($link_text) . ' <span class="dashicons dashicons-external" aria-hidden="true"></span><span class="screen-reader-text">' . esc_html__('(opens in a new tab)', 'checkout-field-visibility-for-woocommerce') . '</span></a>'
            ),
            // The same look as the link at the foot of an accordion.
            'row_class' => 'zamartz-accordion-footer-link',
            'col_span' => 2
        );
    }

    /**
     * Whether the feed that came back is the feed that was asked for.
     *
     * When a feed address answers with a web page instead of a feed (for
     * example because the site redirects its category feeds to the category
     * page), the feed reader looks in that page for any feed it can find and
     * quietly uses the site's main feed. Every section then lists the same
     * latest posts. This spots that, so the section can be left out.
     *
     * A WordPress feed says which page it is the feed of. The feed of
     * /category/partners/ is at /category/partners/feed, so the two are
     * compared: a feed that says it belongs to another page, such as the
     * home page, is not the one that was asked for.
     *
     * @since    2.3.0
     * @param    string  $requested_url  The feed address that was asked for.
     * @param    string  $feed_page_url  The page the feed that came back says it belongs to.
     * @return   bool
     */
    private function is_requested_feed($requested_url, $feed_page_url)
    {
        $requested_path = untrailingslashit((string) wp_parse_url($requested_url, PHP_URL_PATH));
        $requested_page_path = preg_replace('#/feed$#', '', $requested_path);
        $feed_page_path = untrailingslashit((string) wp_parse_url((string) $feed_page_url, PHP_URL_PATH));

        return $requested_page_path === $feed_page_path;
    }

    /**
     * Tidy an item's description for the dashboard.
     *
     * The thumbnail is already shown beside the item, so pictures in the
     * description are dropped: otherwise the featured image shows twice. The
     * "The post ... appeared first on ..." line WordPress adds to feeds is
     * dropped too. Only plain text formatting and links are kept.
     *
     * @since    2.3.0
     * @param    string  $description  The item's description, as it is in the feed.
     * @return   string
     */
    private function clean_feed_description($description)
    {
        $description = preg_replace('#<p>\s*The post\b.*?\bappeared first on\b.*?</p>#is', '', (string) $description);

        $allowed_html = array(
            'p' => array(),
            'br' => array(),
            'strong' => array(),
            'em' => array(),
            'a' => array('href' => array()),
        );

        return trim(wp_kses($description, $allowed_html));
    }

    /**
     * Generate the RSS feed settings for each provided RSS url and title
     *
     * @since    1.0.0
     * @param   string	$feed_url			The URL of the current feed
     * @param   string	$feed_title			The title of the current feed
     * @return  array	$row_data_array		Settings for accordion table HTML generation
     */
    public function get_rss_feed_settings($feed_title, $feed_url)
    {
        // A category's posts are read from the site's own list of posts where it has one. That list is always filtered by category.
        $items = $this->get_category_posts($feed_url);

        // Otherwise the feed is read.
        if (null === $items) {
            $items = $this->get_feed_items($feed_url);
        }

        if (empty($items)) {
            return;
        }

        $row_data_array = array(
            array(
                'data' => array(
                    '<p><strong>' . esc_html($feed_title) . '</strong></p>'
                ),
                'row_class' => 'feed-title-row',
                'col_span' => 2,
                'tabindex' => 0
            )
        );

        $listed_in_section = 0;

        foreach ($items as $item) {
            // Items come newest first, so stopping here keeps the most recent ones.
            if ($listed_in_section >= $this->feed_items_per_section) {
                break;
            }

            $title_txt = $item['title'];
            $link = $item['link'];

            // An item that is in more than one section is listed once, under the first section that has it.
            if (empty($link) || in_array($link, $this->listed_feed_item_links, true)) {
                continue;
            }
            $this->listed_feed_item_links[] = $link;
            $listed_in_section++;

            $utm_campaign = 'utm_campaign=wp-' . strtolower(str_replace(' ', '-', $feed_title));
            $utm_source = '&utm_source=' . rawurlencode(get_zamartz_feed_campaign_source());
            $utm_content = '&utm_content=' . strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $title_txt), '-'));
            $add_to_link = '?' . $utm_campaign . $utm_source . $utm_content;

            $thumbnail = '';
            if (!empty($item['image'])) {
                $thumbnail = '<a href="' . esc_url($link . $add_to_link . '&utm_term=image') . '">
							<img alt="' . esc_attr('Thumbnail for ' . $title_txt) . '" title="' . esc_attr($title_txt) . '" src="' . esc_url($item['image']) . '">
						</a>';
            }

            $row_data_array[] = array(
                'data' => array(
                    $thumbnail,
                    '<div tabindex="0" class="feed-item-title"><a href="' . esc_url($link . $add_to_link . '&utm_term=title') . '">' . esc_html($title_txt) . '</a></div>
                        <div tabindex="0">' . $this->clean_feed_description($item['description']) . '</div>',
                ),
                'row_class' => 'feed-row-content'
            );
        }

        // Only the section's title row is left: every item was already listed under another section.
        if (count($row_data_array) < 2) {
            return;
        }

        // The section ends with a link to its full list on the site.
        $row_data_array[] = $this->get_feed_section_link_row($feed_title, $feed_url);

        return $row_data_array;
    }

    /**
     * Read the posts of one category from the site's own list of posts (the WordPress REST API).
     *
     * This is used for an address in the shape of a WordPress category feed,
     * https://example.com/category/{name}/feed. The category is looked up by
     * its name in the address, then its newest posts are asked for. Unlike a
     * feed, this cannot quietly turn into the site's main feed, so the posts
     * are always the ones in that category.
     *
     * The answer is kept for a day, as feeds are, so the site is asked at
     * most once a day per category however often the dashboard is opened.
     * After a day it is asked again, which is when a new post shows up. A
     * failed request is remembered for an hour.
     *
     * @since    2.3.0
     * @param    string  $feed_url  The address of the category's feed.
     * @return   array|null  The posts, each with 'title', 'link', 'description' and 'image'. An empty array when the category has none. Null when the address is not a category feed or the site could not be asked, so the feed should be read.
     */
    private function get_category_posts($feed_url)
    {
        if (1 !== preg_match('#^(https?://[^/]+)/category/([a-z0-9_-]+)/feed/?$#i', (string) $feed_url, $address_parts)) {
            return null;
        }

        $cache_key = 'zamartz_category_posts_' . md5($feed_url);
        $cached_posts = get_transient($cache_key);

        if (is_array($cached_posts)) {
            return $cached_posts;
        }

        // The site could not be reached a short while ago. It is not asked again until that note runs out.
        if ('unreachable' === $cached_posts) {
            return array();
        }

        $api_url = $address_parts[1] . '/wp-json/wp/v2';

        $categories = $this->get_json($api_url . '/categories?_fields=id&slug=' . rawurlencode(strtolower($address_parts[2])));

        if (null === $categories) {
            return $this->note_site_unreachable($cache_key);
        }

        $posts = array();

        // A category that does not exist has no posts. That is an answer, and it is kept, so the site is not asked again on every page load.
        if (!empty($categories[0]['id'])) {
            $found_posts = $this->get_json($api_url . '/posts?per_page=10&_embed=wp:featuredmedia&_fields=title,link,excerpt,_links,_embedded&categories=' . (int) $categories[0]['id']);

            if (null === $found_posts) {
                return $this->note_site_unreachable($cache_key);
            }

            foreach ($found_posts as $found_post) {
                $featured_image = isset($found_post['_embedded']['wp:featuredmedia'][0]) ? $found_post['_embedded']['wp:featuredmedia'][0] : array();
                $image_url = isset($featured_image['source_url']) ? $featured_image['source_url'] : '';

                // The small square version of the picture is enough for a 100px thumbnail.
                if (isset($featured_image['media_details']['sizes']['thumbnail']['source_url'])) {
                    $image_url = $featured_image['media_details']['sizes']['thumbnail']['source_url'];
                }

                $posts[] = array(
                    'title' => isset($found_post['title']['rendered']) ? html_entity_decode(wp_strip_all_tags($found_post['title']['rendered']), ENT_QUOTES, 'UTF-8') : '',
                    'link' => isset($found_post['link']) ? (string) $found_post['link'] : '',
                    'description' => isset($found_post['excerpt']['rendered']) ? (string) $found_post['excerpt']['rendered'] : '',
                    'image' => (string) $image_url,
                );
            }
        }

        set_transient($cache_key, $posts, DAY_IN_SECONDS);

        return $posts;
    }

    /**
     * Remember for an hour that the site could not be reached.
     *
     * Without this a site that is down would be asked again on every load of
     * the dashboard, each time waiting for the request to give up.
     *
     * @since    2.3.0
     * @param    string  $cache_key  The name the category's posts are kept under.
     * @return   null    Always null, so the caller can fall back to reading the feed this once.
     */
    private function note_site_unreachable($cache_key)
    {
        set_transient($cache_key, 'unreachable', HOUR_IN_SECONDS);

        return null;
    }

    /**
     * Ask an address for JSON and read the answer.
     *
     * @since    2.3.0
     * @param    string  $url  The address to ask.
     * @return   array|null  The answer as an array, or null when the request failed or the answer was not JSON.
     */
    private function get_json($url)
    {
        $response = wp_remote_get($url, array('timeout' => get_zamartz_outside_request_timeout()));

        if (is_wp_error($response) || 200 !== (int) wp_remote_retrieve_response_code($response)) {
            return null;
        }

        $answer = json_decode(wp_remote_retrieve_body($response), true);

        return is_array($answer) ? $answer : null;
    }

    /**
     * Read the items of a feed.
     *
     * @since    2.3.0
     * @param    string  $feed_url  The address of the feed.
     * @return   array  The items, each with 'title', 'link', 'description' and 'image'. Empty when the feed could not be read or is not the feed that was asked for.
     */
    private function get_feed_items($feed_url)
    {
        //Short waits, and a day's cache, for this request only: the hooks are taken off again straight after
        add_action('wp_feed_options', array($this, 'set_zamartz_feed_timeout'));
        add_filter('wp_feed_cache_transient_lifetime', array($this, 'get_zamartz_feed_cache_lifetime'));
        $rss = fetch_feed($feed_url);
        remove_action('wp_feed_options', array($this, 'set_zamartz_feed_timeout'));
        remove_filter('wp_feed_cache_transient_lifetime', array($this, 'get_zamartz_feed_cache_lifetime'));

        if (is_wp_error($rss) || isset($rss->errors)) {
            return array();
        }

        // Leave the section out when the site answered with a different feed than the one asked for.
        if (!$this->is_requested_feed($feed_url, $rss->get_permalink())) {
            return array();
        }

        // The feed's own image, for items that have no picture of their own.
        $feed_image_url = $rss->get_image_url();
        $items = array();

        foreach ($rss->get_items() as $item) {
            $enclosure = $item->get_enclosure();

            $items[] = array(
                'title' => html_entity_decode((string) $item->get_title(), ENT_QUOTES, 'UTF-8'),
                'link' => (string) $item->get_link(),
                'description' => (string) $item->get_description(),
                // Each item starts from the feed's image, so one item's picture is never carried over to the next.
                'image' => ($enclosure && !empty($enclosure->link)) ? $enclosure->link : (string) $feed_image_url,
            );
        }

        return $items;
    }

    /**
     * Wait no longer than get_zamartz_outside_request_timeout() for a feed. Hooked to wp_feed_options while a ZAMARTZ feed is read.
     *
     * @since    2.4.0
     * @param    object  $feed  The SimplePie feed object.
     */
    public function set_zamartz_feed_timeout($feed)
    {
        if (is_object($feed) && method_exists($feed, 'set_timeout')) {
            $feed->set_timeout(get_zamartz_outside_request_timeout());
        }
    }

    /**
     * Keep a ZAMARTZ feed for a day. Hooked to wp_feed_cache_transient_lifetime while a ZAMARTZ feed is read.
     *
     * Before 2.4.0 this was added for the rest of the request, so every feed read after it was kept for a day too.
     *
     * @since    2.4.0
     * @return   int
     */
    public function get_zamartz_feed_cache_lifetime()
    {
        return DAY_IN_SECONDS;
    }

    /**
     * Define feeds for displaying under Ads, partners & affliates accordion 
     *
     * @since    1.0.0
     */
    public function set_ads_feed_url()
    {
        $feed_url = "https://zamartz.com/category";
        $this->rss_feeds['Advertisements'] = "{$feed_url}/advertisement/feed";
        $this->rss_feeds['Featured'] = "{$feed_url}/featured/feed";
        // The category on zamartz.com is "partner", without an s.
        $this->rss_feeds['Partners'] = "{$feed_url}/partner/feed";
        $this->rss_feeds['Affiliate Links'] = "{$feed_url}/affiliate/feed";

        // The link under each section, to its full list on the site.
        $this->feed_section_link_labels = array(
            'Advertisements' => __('All advertisements', 'checkout-field-visibility-for-woocommerce'),
            'Featured' => __('All featured posts', 'checkout-field-visibility-for-woocommerce'),
            'Partners' => __('All partners', 'checkout-field-visibility-for-woocommerce'),
            'Affiliate Links' => __('All affiliates', 'checkout-field-visibility-for-woocommerce'),
        );
    }

    /**
     * Setup accordion for RSS feeds
     *
     * @since    1.0.0
     * @return	 string		$ads_html	Returns the HTML generated accordion for the provided RSS content
     */
    public function rss_feed_setup()
    {
        ob_start();
        $this->print_rss_feed();
        return ob_get_clean();
    }

    /**
     * Print the accordion of rss_feed_setup() in place, escaped where it is printed.
     *
     * @since    2.4.3
     */
    public function print_rss_feed()
    {
        $accordion = $this->get_rss_feed_accordion();
        if ($accordion !== null) {
            $this->generate_accordion_html($accordion['accordion_settings'], $accordion['table_section_array']);
        }
    }

    /**
     * The accordion settings and rows for the RSS feeds, or null when there is nothing to show.
     *
     * @since    2.4.3
     * @return   array|null  'accordion_settings' and 'table_section_array'.
     */
    private function get_rss_feed_accordion()
    {
        //Nothing is asked of zamartz.com without the site's consent or this user's request
        if (!is_zamartz_outside_content_allowed()) {
            return null;
        }

        $rss_feed = $this->rss_feeds;
        if (empty($rss_feed) || !is_array($rss_feed)) {
            return null;
        }

        $table_section_array = array(
            'row_data' => array()
        );
        $row_data = [];
        $i = 0;
        foreach ($rss_feed as $feed_title => $feed_url) {
            $rss_feed_settings = $this->get_rss_feed_settings($feed_title, $feed_url);
            if (empty($rss_feed_settings)) {
                continue;
            }

            if (!empty($row_data)) {
                $row_data = array_merge($row_data, $rss_feed_settings);
            } else {
                $row_data = $rss_feed_settings;
            }
        }
        // No feed had anything to show: leave the whole section out instead of drawing an empty box.
        if (empty($row_data)) {
            return null;
        }

        $table_section_array['row_data'] = $row_data;
        // Each section ends with a link to its own full list, so the box has no single "All Offers" link.

        $accordion_settings = array(
            'type' => '',
            'accordion_class' => '',
            'title' => __("Ads, Partners & Affiliates", "checkout-field-visibility-for-woocommerce")
        );


        return array(
            'accordion_settings' => $accordion_settings,
            'table_section_array' => $table_section_array,
        );
    }
}
