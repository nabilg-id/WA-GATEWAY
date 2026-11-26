import 'package:flutter/material.dart';

class AuthNotifier extends ChangeNotifier {
  bool _isAuthenticated = false;

  bool get isAuthenticated => _isAuthenticated;

  void markAuthenticated() {
    _isAuthenticated = true;
    notifyListeners();
  }

  void markLoggedOut() {
    _isAuthenticated = false;
    notifyListeners();
  }
}
