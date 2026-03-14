import { addFilter } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';
import { createHigherOrderComponent } from '@wordpress/compose';
import { Fragment, useState, useEffect, useRef } from '@wordpress/element';
import { InspectorControls } from '@wordpress/block-editor';
import { PanelBody, CheckboxControl, Spinner, Notice } from '@wordpress/components';
import apiFetch from '@wordpress/api-fetch';

const BLOCK_NAME = 'vk-filter-search-pro/taxonomy-search-pro';

/**
 * taxonomy-search-pro ブロックに excludedTermIds 属性を追加する
 */
addFilter(
	'blocks.registerBlockType',
	'vkfs-taxonomy-filter/add-attributes',
	( settings, name ) => {
		if ( name !== BLOCK_NAME ) {
			return settings;
		}
		return {
			...settings,
			attributes: {
				...settings.attributes,
				excludedTermIds: {
					type: 'array',
					default: [],
					items: { type: 'number' },
				},
			},
		};
	}
);

/**
 * エディターの InspectorControls に除外ターム設定パネルを追加する
 */
const withExcludedTermsControl = createHigherOrderComponent( ( BlockEdit ) => {
	return ( props ) => {
		if ( props.name !== BLOCK_NAME ) {
			return <BlockEdit { ...props } />;
		}

		const { attributes, setAttributes } = props;
		const { isSelectedTaxonomy, excludedTermIds = [] } = attributes;

		const [ terms, setTerms ] = useState( null );
		const [ fetchError, setFetchError ] = useState( false );
		const prevTaxonomyRef = useRef( undefined );

		useEffect( () => {
			// タクソノミーが変更されたとき（初回レンダー以外）に除外タームをリセット
			if (
				prevTaxonomyRef.current !== undefined &&
				prevTaxonomyRef.current !== isSelectedTaxonomy
			) {
				setAttributes( { excludedTermIds: [] } );
			}
			prevTaxonomyRef.current = isSelectedTaxonomy;

			if ( ! isSelectedTaxonomy ) {
				setTerms( [] );
				return;
			}

			setTerms( null ); // ローディング状態
			setFetchError( false );

			apiFetch( {
				path: `/vkfs-taxonomy-filter/v1/terms/${ isSelectedTaxonomy }`,
			} )
				.then( ( data ) => setTerms( data ) )
				.catch( () => {
					setTerms( [] );
					setFetchError( true );
				} );
		}, [ isSelectedTaxonomy ] );

		const toggleTerm = ( termId, checked ) => {
			if ( checked ) {
				setAttributes( {
					excludedTermIds: [ ...excludedTermIds, termId ],
				} );
			} else {
				setAttributes( {
					excludedTermIds: excludedTermIds.filter(
						( id ) => id !== termId
					),
				} );
			}
		};

		return (
			<Fragment>
				<BlockEdit { ...props } />
				{ isSelectedTaxonomy && (
					<InspectorControls>
						<PanelBody
							title={ __(
								'除外するタームの設定',
								'vkfs-taxonomy-filter'
							) }
							initialOpen={ false }
						>
							{ terms === null && (
								<div
									style={ {
										display: 'flex',
										alignItems: 'center',
										gap: '8px',
									} }
								>
									<Spinner />
									<span>
										{ __(
											'タームを読み込み中...',
											'vkfs-taxonomy-filter'
										) }
									</span>
								</div>
							) }
							{ fetchError && (
								<Notice status="error" isDismissible={ false }>
									{ __(
										'タームの取得に失敗しました。',
										'vkfs-taxonomy-filter'
									) }
								</Notice>
							) }
							{ terms !== null &&
								! fetchError &&
								terms.length === 0 && (
									<p>
										{ __(
											'表示できるタームがありません。',
											'vkfs-taxonomy-filter'
										) }
									</p>
								) }
							{ terms !== null &&
								terms.map( ( term ) => (
									<CheckboxControl
										key={ term.id }
										label={ term.name }
										checked={ excludedTermIds.includes(
											term.id
										) }
										onChange={ ( checked ) =>
											toggleTerm( term.id, checked )
										}
									/>
								) ) }
							{ excludedTermIds.length > 0 && (
								<p
									style={ {
										marginTop: '8px',
										fontSize: '12px',
										color: '#757575',
									} }
								>
									{ excludedTermIds.length }
									{ __(
										' 件のタームを除外中',
										'vkfs-taxonomy-filter'
									) }
								</p>
							) }
						</PanelBody>
					</InspectorControls>
				) }
			</Fragment>
		);
	};
}, 'withExcludedTermsControl' );

addFilter(
	'editor.BlockEdit',
	'vkfs-taxonomy-filter/excluded-terms-control',
	withExcludedTermsControl
);
