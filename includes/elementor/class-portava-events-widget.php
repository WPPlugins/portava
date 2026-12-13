<?php
/**
 * Native Elementor widget for the events module. render() delegates to
 * Portava_Events::render(), the same renderer the shortcode uses.
 *
 * Only ever required from the elementor/widgets/register hook.
 *
 * @package Portava
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Portava_Widget_Base' ) ) {
	// Without the (Elementor-dependent) base there is nothing to extend.
	return;
}

if ( ! class_exists( 'Portava_Events_Widget' ) ) {

	class Portava_Events_Widget extends Portava_Widget_Base {

		/**
		 * @return string
		 */
		public function get_name() {
			return 'portava-events';
		}

		/**
		 * @return string
		 */
		public function get_title() {
			return __( 'Portava events', 'portava' );
		}

		/**
		 * @return string
		 */
		public function get_icon() {
			return 'eicon-calendar';
		}

		/**
		 * @return string[]
		 */
		public function get_keywords() {
			return array( 'portava', 'events', 'calendar', 'portal' );
		}

		protected function register_controls() {
			$this->start_controls_section(
				'section_content',
				array(
					'label' => __( 'Events', 'portava' ),
					'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
				)
			);

			$this->add_control(
				'layout',
				array(
					'label'   => __( 'Layout', 'portava' ),
					'type'    => \Elementor\Controls_Manager::SELECT,
					'default' => 'grid',
					'options' => array(
						'grid' => __( 'Grid', 'portava' ),
						'list' => __( 'List', 'portava' ),
					),
				)
			);

			$this->add_responsive_control(
				'columns',
				array(
					'label'     => __( 'Columns', 'portava' ),
					'type'      => \Elementor\Controls_Manager::SLIDER,
					'range'     => array(
						'px' => array(
							'min'  => 1,
							'max'  => 4,
							'step' => 1,
						),
					),
					'default'   => array( 'size' => 3 ),
					'selectors' => array(
						'{{WRAPPER}} .portava-events' => '--portava-columns: {{SIZE}};',
					),
					'condition' => array( 'layout' => 'grid' ),
				)
			);

			$this->add_control(
				'limit',
				array(
					'label'   => __( 'Number of events', 'portava' ),
					'type'    => \Elementor\Controls_Manager::NUMBER,
					'min'     => 1,
					'max'     => 24,
					'step'    => 1,
					'default' => 6,
				)
			);

			$this->add_control(
				'category',
				array(
					'label'       => __( 'Category', 'portava' ),
					'type'        => \Elementor\Controls_Manager::TEXT,
					'default'     => '',
					'description' => __( 'Leave empty for all categories.', 'portava' ),
				)
			);

			$this->add_control(
				'tabs',
				array(
					'label'       => __( 'Show category tabs', 'portava' ),
					'type'        => \Elementor\Controls_Manager::SWITCHER,
					'default'     => '',
					'description' => __( 'Visitors see every event first, then pick a category to narrow it down. Off while a category is set above.', 'portava' ),
				)
			);

			$this->add_control(
				'show_image',
				array(
					'label'   => __( 'Show image', 'portava' ),
					'type'    => \Elementor\Controls_Manager::SWITCHER,
					'default' => 'yes',
				)
			);

			$this->add_control(
				'show_date',
				array(
					'label'   => __( 'Show date', 'portava' ),
					'type'    => \Elementor\Controls_Manager::SWITCHER,
					'default' => 'yes',
				)
			);

			$this->add_control(
				'show_venue',
				array(
					'label'   => __( 'Show venue', 'portava' ),
					'type'    => \Elementor\Controls_Manager::SWITCHER,
					'default' => 'yes',
				)
			);

			$this->add_control(
				'show_summary',
				array(
					'label'   => __( 'Show summary', 'portava' ),
					'type'    => \Elementor\Controls_Manager::SWITCHER,
					'default' => 'yes',
				)
			);

			$this->add_control(
				'empty_message',
				array(
					'label'   => __( 'Empty-state text', 'portava' ),
					'type'    => \Elementor\Controls_Manager::TEXT,
					'default' => __( 'No upcoming events.', 'portava' ),
				)
			);

			$this->end_controls_section();

			$this->start_controls_section(
				'section_style',
				array(
					'label' => __( 'Style', 'portava' ),
					'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
				)
			);

			$this->add_control(
				'accent',
				array(
					'label'     => __( 'Accent colour', 'portava' ),
					'type'      => \Elementor\Controls_Manager::COLOR,
					'selectors' => array(
						// The tab row sits beside the list, not inside it.
						'{{WRAPPER}} .portava-events, {{WRAPPER}} .portava-tabbed' => '--portava-accent: {{VALUE}};',
					),
				)
			);

			$this->add_control(
				'card_background',
				array(
					'label'     => __( 'Card background', 'portava' ),
					'type'      => \Elementor\Controls_Manager::COLOR,
					'selectors' => array(
						'{{WRAPPER}} .portava-card' => 'background-color: {{VALUE}};',
					),
				)
			);

			$this->add_control(
				'border_radius',
				array(
					'label'      => __( 'Border radius', 'portava' ),
					'type'       => \Elementor\Controls_Manager::SLIDER,
					'size_units' => array( 'px' ),
					'range'      => array(
						'px' => array(
							'min' => 0,
							'max' => 48,
						),
					),
					'selectors'  => array(
						'{{WRAPPER}} .portava-events' => '--portava-radius: {{SIZE}}{{UNIT}};',
					),
				)
			);

			$this->add_control(
				'gap',
				array(
					'label'      => __( 'Gap', 'portava' ),
					'type'       => \Elementor\Controls_Manager::SLIDER,
					'size_units' => array( 'px' ),
					'range'      => array(
						'px' => array(
							'min' => 0,
							'max' => 80,
						),
					),
					'selectors'  => array(
						'{{WRAPPER}} .portava-events' => '--portava-gap: {{SIZE}}{{UNIT}};',
					),
				)
			);

			$this->add_group_control(
				\Elementor\Group_Control_Typography::get_type(),
				array(
					'name'     => 'title_typography',
					'label'    => __( 'Title typography', 'portava' ),
					'selector' => '{{WRAPPER}} .portava-card-title, {{WRAPPER}} .portava-card-title a',
				)
			);

			$this->add_control(
				'text_color',
				array(
					'label'     => __( 'Text colour', 'portava' ),
					'type'      => \Elementor\Controls_Manager::COLOR,
					'selectors' => array(
						'{{WRAPPER}} .portava-card' => 'color: {{VALUE}};',
					),
				)
			);

			$this->end_controls_section();
		}

		protected function render() {
			$settings = $this->get_settings_for_display();

			$columns = 3;
			if ( isset( $settings['columns']['size'] ) && $settings['columns']['size'] ) {
				$columns = (int) $settings['columns']['size'];
			}

			$args = array(
				'layout'        => isset( $settings['layout'] ) ? (string) $settings['layout'] : 'grid',
				'columns'       => $columns,
				'limit'         => isset( $settings['limit'] ) ? (int) $settings['limit'] : 6,
				'category'      => isset( $settings['category'] ) ? (string) $settings['category'] : '',
				'show_image'    => $this->portava_bool( $settings, 'show_image' ),
				'show_date'     => $this->portava_bool( $settings, 'show_date' ),
				'show_venue'    => $this->portava_bool( $settings, 'show_venue' ),
				'show_summary'  => $this->portava_bool( $settings, 'show_summary' ),
				'empty_message' => isset( $settings['empty_message'] ) ? (string) $settings['empty_message'] : '',
				'tabs'          => $this->portava_bool( $settings, 'tabs', false ),
				// Colours stay with Elementor's selector-generated CSS; passing
				// them as args too would pin them inline and defeat the controls.
			);

			// Escaped here, at output: the markup through wp_kses() with the
			// plugin's allowed list, the JSON-LD printed as an inline script tag.
			$parts = Portava_Events::render_parts( $args );
			echo wp_kses( $parts['html'], Portava_Kses::allowed_html() );
			Portava_Kses::print_json_ld( $parts['schema'] );
		}
	}
}
