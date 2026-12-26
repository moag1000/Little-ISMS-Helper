import { describe, it, expect, afterEach } from 'vitest';
import Controller from '../../../assets/controllers/form_collection_controller.js';
import { mount, stopAll } from '../support/mount.js';

const FIXTURE = `
  <div class="frame">
    <div data-controller="form-collection" data-form-collection-add-label-value="Add" data-form-collection-remove-label-value="Remove"
         data-prototype="&lt;div&gt;&lt;input name=&quot;c[__name__][ref]&quot;&gt;&lt;/div&gt;">
      <div><input name="c[0][ref]"></div>
    </div>
  </div>`;

describe('form collection rows', () => {
    afterEach(() => stopAll());

    it('adds a row numbered after the existing ones and removes a row again', async () => {
        const { element } = await mount('form-collection', Controller, FIXTURE);
        const list = element;
        expect(list.children.length).toBe(1);

        const add = element.parentElement.querySelector(':scope > button');
        add.click();
        expect(list.children.length).toBe(2);
        expect(list.children[1].querySelector('input').name).toBe('c[1][ref]');

        list.children[0].querySelector('button').click();
        expect(list.children.length).toBe(1);
        expect(list.children[0].querySelector('input').name).toBe('c[1][ref]');
    });
});
