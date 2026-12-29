/**
 * "Review question" in the editor: a Group marked in its metadata, so it keeps
 * the theme's Group styles and stays a plain Group without this plugin. The
 * mark can be set on any Group. Saving the page opens its thread
 * (src/Questions.php), found again by the block's HTML anchor.
 */
(({ blocks, blockEditor, components, compose, data, element, hooks, i18n }) => {
  const { __ } = i18n;
  const el = element.createElement;
  const isQuestion = (attributes) => !!(attributes.metadata && attributes.metadata.reviewQuestion);

  blocks.registerBlockVariation('core/group', {
    name: 'wprc-question',
    title: __('Review question', 'wp-review-comments'),
    description: __('A question to the people reviewing the site. It is open in the review panel until someone answers it.', 'wp-review-comments'),
    icon: 'format-chat',
    scope: ['inserter'],
    keywords: ['review', 'comment', 'question'],
    attributes: { metadata: { reviewQuestion: true } },
    innerBlocks: [
      ['core/heading', { level: 3, placeholder: __('Your question', 'wp-review-comments') }],
      ['core/paragraph', { placeholder: __('What they need to know to answer it', 'wp-review-comments') }],
    ],
    isActive: isQuestion,
  });

  /** Anchors of the page's other questions: a copied block brings its own along. */
  function anchorTaken(clientId, anchor) {
    const { getClientIdsWithDescendants, getBlockAttributes } = data.select('core/block-editor');
    for (const id of getClientIdsWithDescendants()) {
      if (id === clientId) return false;
      if ((getBlockAttributes(id) || {}).anchor === anchor) return true;
    }
    return false;
  }

  function QuestionPanel({ clientId, attributes, setAttributes }) {
    const on = isQuestion(attributes);
    const { anchor } = attributes;

    element.useEffect(() => {
      if (on && (!anchor || anchorTaken(clientId, anchor))) setAttributes({ anchor: 'question-' + clientId.slice(0, 8) });
    }, [on, anchor]);

    return el(blockEditor.InspectorControls, {},
      el(components.PanelBody, { title: __('Review', 'wp-review-comments'), initialOpen: on },
        el(components.ToggleControl, {
          __nextHasNoMarginBottom: true,
          label: __('Ask reviewers for an answer', 'wp-review-comments'),
          help: __('Shows as open in the review panel until someone answers it.', 'wp-review-comments'),
          checked: on,
          onChange: (value) => {
            const { reviewQuestion, ...metadata } = attributes.metadata || {};
            setAttributes({ metadata: value ? { ...metadata, reviewQuestion: true } : metadata });
          },
        })));
  }

  hooks.addFilter('editor.BlockEdit', 'wprc/question', compose.createHigherOrderComponent((BlockEdit) => (props) => (
    props.name === 'core/group'
      ? el(element.Fragment, {}, el(BlockEdit, props), el(QuestionPanel, props))
      : el(BlockEdit, props)
  ), 'withReviewQuestion'));
})(window.wp);
