import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../state.dart';
import 'account.dart';
import 'cart.dart';
import 'catalog.dart';
import 'requests.dart';

/// التنقل الرئيسي: البيع ← السلة ← طلباتي ← حسابي
class HomeShell extends StatefulWidget {
  const HomeShell({super.key});

  static void goTo(BuildContext context, int tab) => context.findAncestorStateOfType<_HomeShellState>()?.setTab(tab);

  @override
  State<HomeShell> createState() => _HomeShellState();
}

class _HomeShellState extends State<HomeShell> {
  int _tab = 0;
  final _requestsKey = GlobalKey<RequestsScreenState>();

  void setTab(int t) {
    setState(() => _tab = t);
    if (t == 2) _requestsKey.currentState?.refresh();
  }

  @override
  Widget build(BuildContext context) {
    final count = context.select<AppState, int>((a) => a.cartCount);
    return Scaffold(
      // لكل تبويب رسائله الخاصة: التنبيه يطلع فوق زر السلة العائم بدل ما يغطيه
      body: IndexedStack(index: _tab, children: [
        for (final tab in [const CatalogScreen(), const CartScreen(), RequestsScreen(key: _requestsKey), const AccountScreen()]) ScaffoldMessenger(child: tab),
      ]),
      bottomNavigationBar: NavigationBar(
        selectedIndex: _tab,
        onDestinationSelected: setTab,
        destinations: [
          const NavigationDestination(icon: Icon(Icons.storefront_outlined), selectedIcon: Icon(Icons.storefront_rounded), label: 'البيع'),
          NavigationDestination(
            icon: Badge(isLabelVisible: count > 0, label: Text('$count'), child: const Icon(Icons.shopping_bag_outlined)),
            // فوق مؤشر الحبر: الشارة بلون معكوس حتى تبان
            selectedIcon: Badge(
              isLabelVisible: count > 0,
              backgroundColor: Theme.of(context).colorScheme.onPrimary,
              textColor: Theme.of(context).colorScheme.primary,
              label: Text('$count'),
              child: const Icon(Icons.shopping_bag_rounded),
            ),
            label: 'السلة',
          ),
          const NavigationDestination(icon: Icon(Icons.receipt_long_outlined), selectedIcon: Icon(Icons.receipt_long_rounded), label: 'طلباتي'),
          const NavigationDestination(icon: Icon(Icons.person_outline_rounded), selectedIcon: Icon(Icons.person_rounded), label: 'حسابي'),
        ],
      ),
    );
  }
}
