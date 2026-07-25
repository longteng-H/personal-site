<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

function themeConfig($form)
{
    $logoText = new \Typecho\Widget\Helper\Form\Element\Text(
        'logoText',
        null,
        'JY',
        _t('导航栏 Logo 文字'),
        _t('显示在导航栏左侧的标识文字')
    );
    $form->addInput($logoText);

    $sidebarBlock = new \Typecho\Widget\Helper\Form\Element\Checkbox(
        'sidebarBlock',
        [
            'ShowRecentPosts'    => _t('显示最新文章'),
            'ShowRecentComments' => _t('显示最近回复'),
            'ShowCategory'       => _t('显示分类'),
            'ShowArchive'        => _t('显示归档'),
        ],
        ['ShowRecentPosts', 'ShowCategory', 'ShowArchive'],
        _t('侧边栏显示')
    );
    $form->addInput($sidebarBlock->multiMode());
}
