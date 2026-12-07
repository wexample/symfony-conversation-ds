import Component from '@wexample/symfony-loader/js/Class/Component';
import LiveUpdatesService from '@wexample/symfony-loader/js/Services/LiveUpdatesService';
import FaviconBadge from '@wexample/symfony-design-system/js/Class/FaviconBadge';
import { countApply } from '@wexample/symfony-design-system/js/Helper/CountHelper';
import { toolDockCountApply } from '@wexample/symfony-design-system/js/Helper/ToolDockHelper';

// What the server says on a person's topic as the lines waiting for them
// change (ConversationUnreadService): `{ unread, conversations }`, the total
// and, by conversation id, those with something waiting.
const EVENT_UNREAD = 'conversation-unread';

export default class extends Component {
  protected async activateListeners(): Promise<void> {
    await super.activateListeners();

    const { user, tool, unread } = this.el.dataset;

    // As the page was drawn: a dot on its icon while anything waits.
    void FaviconBadge.setWaiting(Number(unread) > 0);

    if (!user) {
      return;
    }

    try {
      await this.app.getServiceOrFail(LiveUpdatesService).connectToEntity({
        entityName: 'user',
        id: user,
        owner: this,
        onMessage: (connection, payload) => {
          if (payload?.event !== EVENT_UNREAD) {
            return;
          }

          const total = Number(payload.data?.unread) || 0;
          const byConversation: Record<string, number> = payload.data?.conversations ?? {};

          void FaviconBadge.setWaiting(total > 0);

          if (tool) {
            toolDockCountApply(tool, total);
          }

          // Each tab of the conversations, wherever they are drawn — the dock, their page.
          document.querySelectorAll<HTMLElement>('.avatar-tabs--tab[data-tab-key]').forEach((tab) => {
            const count = tab.querySelector<HTMLElement>('.count');

            if (count) {
              countApply(count, Number(byConversation[tab.dataset.tabKey ?? '']) || 0);
            }
          });
        },
      });
    } catch {
      // Not open to subscription here: the counts stay what the page said.
    }
  }

  protected async deactivateListeners(): Promise<void> {
    this.app.getServiceOrFail(LiveUpdatesService).disconnectOwner(this);

    await super.deactivateListeners();
  }
}
