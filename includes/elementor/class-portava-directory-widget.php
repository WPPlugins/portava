<?php
/**
 * Native Elementor widget for the directory module. render() delegates to
 * Portava_Directory::render(), the same renderer the shortcode uses.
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

if ( ! class_exists( 'Portava_Directory_Widget' ) ) {

	class Portava_Directory_Widget extends Portava_Widget_Base {

		/**
		 * @return string
		 */
		public function get_name() {
			return 'portava-directory';
		}

		/**
		 * @return string
		 */
		public function get_title() {
			return __( 'Portava directory', 'portava' );
		}

		/**
		 * @return string
		 */
		public function get_icon() {
			return 'eicon-person';
		}

		/**
		 * @return string[]
		 */
		public function get_keywords() {
			return array( 'portava', 'directory', 'members', 'businesses', 'portal' );
		}

		protected function register_controls() {
			$this->start_controls_section(
				'section_content',
				array(
					'label' => __( 'Directory', 'portava' ),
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
						'{{WRAPPER}} .portava-directory' => '--portava-columns: {{SIZE}};',
					),
					'condition' => array( 'layout' => 'grid' ),
				)
			);

			$this->add_control(
				'limit',
				array(
					'label'   => __( 'Number of businesses', 'portava' ),
					'type'    => \Elementor\Controls_Manager::NUMBER,
					'min'     => 1,
					'max'     => 50,
					'step'    => 1,
					'default' => 12,
				)
			);

			$this->add_control(
				'industry',
				array(
					'label'       => __( 'Industry', 'portava' ),
					'type'        => \Elementor\Controls_Manager::TEXT,
					'default'     => '',
					'description' => __( 'Leave empty for all industries.', 'portava' ),
				)
			);

			$this->add_control(
				'tabs',
				array(
					'label'       => __( 'Show industry tabs', 'portava' ),
					'type'        => \Elementor\Controls_Manager::SWITCHER,
					'default'     => '',
					'description' => __( 'Visitors see every business first, then pick an industry to narrow it down. Off while an industry is set above.', 'portava' ),
				)
			);

			$this->add_control(
				'show_logo',
				array(
					'label'   => __( 'Show logo', 'portava' ),
					'type'    => \Elementor\Controls_Manager::SWITCHER,
					'default' => 'yes',
				)
			);

			$this->add_control(
				'show_industry',
				array(
					'label'   => __( 'Show industry', 'portava' ),
					'type'    => \Elementor\Controls_Manager::SWITCHER,
					'default' => 'yes',
				)
			);

			$this->add_control(
				'show_tagline',
				array(
					'label'   => __( 'Show tagline', 'portava' ),
					'type'    => \Elementor\Controls_Manager::SWITCHER,
					'default' => 'yes',
				)
			);

			$this->add_control(
				'empty_message',
				array(
					'label'   => __( 'Empty-state text', 'portava' ),
					'type'    => \Elementor\Controls_Manager::TEXT,
					'default' => __( 'No businesses listed yet.', 'portava' ),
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
						'{{WRAPPER}} .portava-directory, {{WRAPPER}} .portava-tabbed' => '--portava-accent: {{VALUE}};',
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
						'{{WRAPPER}} .portava-directory' => '--portava-radius: {{SIZE}}{{UNIT}};',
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
						'{{WRAPPER}} .portava-directory' => '--portava-gap: {{SIZE}}{{UNIT}};',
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
				'limit'         => isset( $settings['limit'] ) ? (int) $settings['limit'] : 12,
				'industry'      => isset( $settings['industry'] ) ? (string) $settings['industry'] : '',
				'show_logo'     => $this->portava_bool( $settings, 'show_logo' ),
				'show_industry' => $this->portava_bool( $settings, 'show_industry' ),
				'show_tagline'  => $this->portava_bool( $settings, 'show_tagline' ),
				'empty_message' => isset( $settings['empty_message'] ) ? (string) $settings['empty_message'] : '',
				'tabs'          => $this->portava_bool( $settings, 'tabs', false ),
				// Colours stay with Elementor's selector-generated CSS; passing
				// them as args too would pin them inline and defeat the controls.
			);

			// Escaped here, at output: the markup through wp_kses() with the
			// plugin's allowed list, the JSON-LD printed as an inline script tag.
			$parts = Portava_Directory::render_parts( $args );
			echo wp_kses( $parts['html'], Portava_Kses::allowed_html() );
			Portava_Kses::print_json_ld( $parts['schema'] );
		}
	}
}
