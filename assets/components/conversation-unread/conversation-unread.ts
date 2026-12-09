import BrowserTab from '@wexample/symfony-loader/js/Class/BrowserTab';
import Component from '@wexample/symfony-loader/js/Class/Component';
import LiveUpdatesService from '@wexample/symfony-loader/js/Services/LiveUpdatesService';
import FaviconBadge from '@wexample/symfony-design-system/js/Class/FaviconBadge';
import { countApply } from '@wexample/symfony-design-system/js/Helper/CountHelper';
import { toolDockCountApply } from '@wexample/symfony-design-system/js/Helper/ToolDockHelper';

// What the server says on a person's topic as the lines waiting for them
// change (ConversationUnreadService): `{ unread, conversations }`, the total
// and, by conversation id, those with something waiting.
const EVENT_UNREAD = 'conversation-unread';

// What waits for this browser tab (ConversationUnreadService::byTabFor): a
// line of every tab — a person's —, or one of this tab — an agent's answer
// to it. Said by a server knowing no tab: then, anything waiting.
function waitsHere(byTab: { everywhere?: number; tabs?: Record<string, number> } | null | undefined, total: number): boolean {
  if (!byTab || typeof byTab !== 'object') {
    return total > 0;
  }

  return (Number(byTab.everywhere) || 0) > 0 || (Number(byTab.tabs?.[BrowserTab.current().id]) || 0) > 0;
}

function parsed(json: string | undefined): any {
  try {
    return json ? JSON.parse(json) : null;
  } catch {
    return null;
  }
}

export default class extends Component {
  protected async activateListeners(): Promise<void> {
    await super.activateListeners();

    const { user, tool, unread, unreadByTab } = this.el.dataset;

    // As the page was drawn: a dot on its icon while anything waits for this tab.
    void FaviconBadge.setWaiting(waitsHere(parsed(unreadByTab), Number(unread) || 0));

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

          void FaviconBadge.setWaiting(waitsHere(payload.data, total));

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
